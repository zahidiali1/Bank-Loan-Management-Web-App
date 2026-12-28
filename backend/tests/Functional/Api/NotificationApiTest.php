<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use App\Entity\Notification;
use App\Message\SendNotificationEmailMessage;
use App\MessageHandler\SendNotificationEmailHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class NotificationApiTest extends WebTestCase
{
    use MailerAssertionsTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $config = $this->em->getConfiguration();
        if (method_exists($config, 'setNativeLazyObjects')) {
            $config->setNativeLazyObjects(true);
        }
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $limiterPool = static::getContainer()->get('cache.rate_limiter');
        if ($limiterPool instanceof \Psr\Cache\CacheItemPoolInterface) {
            $limiterPool->clear();
        }
    }

    public function testApplicationLifecycleNotificationsChannelsEmailAndReadState(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER, AppUser::NOTIFICATION_CHANNEL_BOTH);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN, AppUser::NOTIFICATION_CHANNEL_EMAIL);

        $tokens = $this->loginAll();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '12000.00',
            'requestedTermMonths' => 12,
            'purpose' => 'Home renovation',
            'currency' => 'MAD',
        ], $tokens['officer']);
        self::assertResponseStatusCodeSame(201);
        $applicationId = (string) $this->decode()['loanApplication']['id'];
        $applicationRef = (string) $this->decode()['loanApplication']['reference'];

        $this->json('POST', '/api/loan-applications/'.$applicationId.'/submit', [], $tokens['officer']);
        self::assertResponseIsSuccessful();

        // The in-memory transport is reset on each kernel reboot, so read the queued
        // email jobs immediately after the request that dispatched them.
        $submittedMessages = $this->sentMessages($this->transport());

        // Reviewers get the submission notification; the submitting officer does not.
        $analystList = $this->notifications($tokens['analyst']);
        self::assertSame(1, $analystList['unreadCount']);
        self::assertCount(1, $analystList['items']);
        $analystNotification = $analystList['items'][0];
        self::assertSame(Notification::TYPE_APPLICATION_SUBMITTED, $analystNotification['type']);
        self::assertSame('New loan application submitted', $analystNotification['title']);
        self::assertStringContainsString($applicationRef, $analystNotification['message']);
        self::assertStringContainsString('Sara El Amrani', $analystNotification['message']);
        self::assertStringContainsString('12,000.00 MAD', $analystNotification['message']);
        self::assertSame('IN_APP', $analystNotification['channel']);
        self::assertSame('LoanApplication', $analystNotification['relatedEntityType']);
        self::assertSame($applicationId, $analystNotification['relatedEntityId']);
        self::assertFalse($analystNotification['isRead']);
        self::assertNull($analystNotification['readAt']);
        self::assertNull($analystNotification['emailSentAt']);

        $managerList = $this->notifications($tokens['manager']);
        self::assertSame(1, $managerList['unreadCount']);
        self::assertSame('BOTH', $managerList['items'][0]['channel']);
        $managerNotificationId = (string) $managerList['items'][0]['id'];

        // EMAIL-only preference: stored for delivery but hidden from the in-app centre.
        $adminList = $this->notifications($tokens['admin']);
        self::assertSame(0, $adminList['unreadCount']);
        self::assertSame(0, $adminList['pagination']['total']);
        self::assertSame([], $adminList['items']);

        $officerList = $this->notifications($tokens['officer']);
        self::assertSame(0, $officerList['unreadCount']);
        self::assertSame([], $officerList['items']);

        $submitted = $this->em->getRepository(Notification::class)->findBy(['type' => Notification::TYPE_APPLICATION_SUBMITTED]);
        self::assertCount(3, $submitted);
        $byRecipient = [];
        foreach ($submitted as $notification) {
            $byRecipient[$notification->getRecipient()?->getEmail() ?? ''] = $notification;
        }
        self::assertSame('IN_APP', $byRecipient['analyst@bank.local']->getChannel());
        self::assertSame('BOTH', $byRecipient['manager@bank.local']->getChannel());
        self::assertSame('EMAIL', $byRecipient['admin@bank.local']->getChannel());
        self::assertFalse($byRecipient['admin@bank.local']->isVisibleInApp());

        // Only the BOTH and EMAIL recipients get an email job queued.
        self::assertCount(2, $submittedMessages);
        $byNotification = [];
        foreach ($submittedMessages as $message) {
            $byNotification[$message->notificationId] = $message;
        }
        $managerNotification = $byRecipient['manager@bank.local'];
        $adminNotification = $byRecipient['admin@bank.local'];
        self::assertArrayHasKey((string) $managerNotification->getId(), $byNotification);
        self::assertArrayHasKey((string) $adminNotification->getId(), $byNotification);
        self::assertArrayNotHasKey((string) $byRecipient['analyst@bank.local']->getId(), $byNotification);

        // The async worker sends the email, renders the template and records the timestamp.
        /** @var SendNotificationEmailHandler $handler */
        $handler = static::getContainer()->get(SendNotificationEmailHandler::class);
        $handler($byNotification[(string) $managerNotification->getId()]);
        self::assertEmailCount(1);
        $email = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('New loan application submitted', $email->getSubject());
        self::assertSame('manager@bank.local', $email->getTo()[0]->getAddress());
        self::assertStringContainsString('Hello Test', (string) $email->getHtmlBody());
        self::assertStringContainsString($applicationRef, (string) $email->getHtmlBody());
        self::assertStringContainsString('/loans/applications/'.$applicationId, (string) $email->getHtmlBody());
        $this->em->refresh($managerNotification);
        self::assertNotNull($managerNotification->getEmailSentAt());

        // Re-processing the same job is idempotent.
        $handler($byNotification[(string) $managerNotification->getId()]);
        self::assertEmailCount(1);

        $handler($byNotification[(string) $adminNotification->getId()]);
        self::assertEmailCount(2);
        $adminEmail = self::getMailerMessage(1);
        self::assertInstanceOf(Email::class, $adminEmail);
        self::assertSame('admin@bank.local', $adminEmail->getTo()[0]->getAddress());
        $this->em->refresh($adminNotification);
        self::assertNotNull($adminNotification->getEmailSentAt());

        // Unknown or already-sent notifications are ignored by the handler.
        $handler(new SendNotificationEmailMessage('00000000-0000-0000-0000-000000000000'));
        self::assertEmailCount(2);

        // Review -> approval -> disbursement -> repayment notifications.
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/review', [], $tokens['analyst']);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/approve', ['comment' => 'Looks good'], $tokens['manager']);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/disburse', [], $tokens['manager']);
        self::assertResponseStatusCodeSame(201);
        $disbursed = $this->decode();
        $loanId = (string) $disbursed['loan']['id'];
        $loanRef = (string) $disbursed['loan']['reference'];

        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '500.00',
            'method' => 'CASH',
        ], $tokens['officer']);
        self::assertResponseStatusCodeSame(201);
        $repaymentRef = (string) $this->decode()['repayment']['reference'];
        $repaymentMessages = $this->sentMessages($this->transport());

        $officerList = $this->notifications($tokens['officer'], ['limit' => 2]);
        self::assertSame(3, $officerList['unreadCount']);
        self::assertSame(3, $officerList['pagination']['total']);
        self::assertSame(2, $officerList['pagination']['pages']);
        self::assertCount(2, $officerList['items']);
        self::assertSame(Notification::TYPE_LOAN_DISBURSED, $officerList['items'][0]['type']);
        self::assertSame('Loan', $officerList['items'][0]['relatedEntityType']);
        self::assertSame($loanId, $officerList['items'][0]['relatedEntityId']);
        self::assertSame(Notification::TYPE_APPLICATION_APPROVED, $officerList['items'][1]['type']);

        $officerPageTwo = $this->notifications($tokens['officer'], ['limit' => 2, 'page' => 2]);
        self::assertCount(1, $officerPageTwo['items']);
        self::assertSame(Notification::TYPE_APPLICATION_UNDER_REVIEW, $officerPageTwo['items'][0]['type']);

        $managerList = $this->notifications($tokens['manager']);
        self::assertSame(2, $managerList['unreadCount']);
        $repaymentNotification = $managerList['items'][0];
        self::assertSame(Notification::TYPE_REPAYMENT_RECORDED, $repaymentNotification['type']);
        self::assertStringContainsString($repaymentRef, $repaymentNotification['message']);
        self::assertStringContainsString('500.00 MAD', $repaymentNotification['message']);
        self::assertStringContainsString($loanRef, $repaymentNotification['message']);
        self::assertSame($loanId, $repaymentNotification['relatedEntityId']);
        // The repayment notice for the manager (BOTH) was queued for email; the officer is IN_APP only.
        self::assertCount(1, $repaymentMessages);
        self::assertSame((string) $repaymentNotification['id'], $repaymentMessages[0]->notificationId);

        // Unread count endpoint.
        $this->client->request('GET', '/api/notifications/unread-count', server: $this->authHeaders($tokens['officer']));
        self::assertResponseIsSuccessful();
        self::assertSame(3, $this->decode()['unreadCount']);

        // Unread filter.
        $unreadOnly = $this->notifications($tokens['officer'], ['unread' => '1', 'limit' => 50]);
        self::assertSame(3, $unreadOnly['pagination']['total']);

        // Mark a single notification as read.
        $firstId = (string) $officerList['items'][0]['id'];
        $this->client->request('POST', '/api/notifications/'.$firstId.'/read', server: $this->authHeaders($tokens['officer']));
        self::assertResponseIsSuccessful();
        $read = $this->decode();
        self::assertTrue($read['notification']['isRead']);
        self::assertNotNull($read['notification']['readAt']);
        self::assertSame(2, $read['unreadCount']);

        // Marking it again is harmless.
        $this->client->request('POST', '/api/notifications/'.$firstId.'/read', server: $this->authHeaders($tokens['officer']));
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->decode()['unreadCount']);

        // Another user's notification cannot be read (404), and the owner keeps it unread.
        $this->client->request('POST', '/api/notifications/'.$managerNotificationId.'/read', server: $this->authHeaders($tokens['officer']));
        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->em->getRepository(Notification::class)->find($managerNotificationId)?->getReadAt());
        $this->client->request('POST', '/api/notifications/not-a-uuid/read', server: $this->authHeaders($tokens['officer']));
        self::assertResponseStatusCodeSame(404);

        // Mark all remaining notifications as read.
        $this->client->request('POST', '/api/notifications/read-all', server: $this->authHeaders($tokens['officer']));
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->decode()['updated']);
        self::assertSame(0, $this->decode()['unreadCount']);

        $afterReadAll = $this->notifications($tokens['officer']);
        self::assertSame(0, $afterReadAll['unreadCount']);
        self::assertSame(0, $this->notifications($tokens['officer'], ['unread' => '1'])['pagination']['total']);
        foreach ($afterReadAll['items'] as $item) {
            self::assertTrue($item['isRead']);
            self::assertNotNull($item['readAt']);
        }

        // Read state is per user: the manager still has unread notifications.
        self::assertSame(2, $this->notifications($tokens['manager'])['unreadCount']);

        // Authentication is required.
        $this->client->request('GET', '/api/notifications');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/api/notifications/read-all');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRejectedApplicationNotifiesOnlyActiveSubmitter(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN, AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $this->createUser('inactive@bank.local', AppUser::ROLE_CREDIT_ANALYST, AppUser::NOTIFICATION_CHANNEL_IN_APP, false);

        $tokens = $this->loginAll();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '5000.00',
            'requestedTermMonths' => 12,
            'purpose' => 'Car repair',
        ], $tokens['officer']);
        self::assertResponseStatusCodeSame(201);
        $applicationId = (string) $this->decode()['loanApplication']['id'];

        $this->json('POST', '/api/loan-applications/'.$applicationId.'/submit', [], $tokens['officer']);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/review', [], $tokens['analyst']);
        self::assertResponseIsSuccessful();

        // The inactive analyst must never receive notifications.
        $inactive = $this->user('inactive@bank.local');
        self::assertCount(
            0,
            $this->em->getRepository(Notification::class)->findBy(['recipient' => $inactive]),
        );

        $this->json('POST', '/api/loan-applications/'.$applicationId.'/reject', ['reason' => 'Insufficient income'], $tokens['manager']);
        self::assertResponseIsSuccessful();

        $officerList = $this->notifications($tokens['officer']);
        self::assertSame(2, $officerList['unreadCount']);
        $latest = $officerList['items'][0];
        self::assertSame(Notification::TYPE_APPLICATION_REJECTED, $latest['type']);
        self::assertSame('Application rejected', $latest['title']);
        self::assertStringContainsString('Insufficient income', $latest['message']);
        self::assertSame($applicationId, $latest['relatedEntityId']);

        // All users are IN_APP in this scenario, so nothing was queued for email.
        self::assertCount(0, $this->sentMessages($this->transport()));
        self::assertEmailCount(0);
    }

    /**
     * @param array<string, scalar> $query
     * @return array{items: list<array<string, mixed>>, unreadCount: int, pagination: array<string, int>}
     */
    private function notifications(string $token, array $query = []): array
    {
        $qs = $query !== [] ? '?'.http_build_query($query) : '';
        $this->client->request('GET', '/api/notifications'.$qs, server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array<string, mixed>>, unreadCount: int, pagination: array<string, int>} $data */
        $data = $this->decode();

        return $data;
    }

    private function transport(): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * @return list<SendNotificationEmailMessage>
     */
    private function sentMessages(InMemoryTransport $transport): array
    {
        $messages = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof SendNotificationEmailMessage) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * @return array{officer: string, analyst: string, manager: string, admin: string}
     */
    private function loginAll(): array
    {
        return [
            'officer' => $this->login('officer@bank.local'),
            'analyst' => $this->login('analyst@bank.local'),
            'manager' => $this->login('manager@bank.local'),
            'admin' => $this->login('admin@bank.local'),
        ];
    }

    private function createUser(string $email, string $role, string $channel, bool $active = true): void
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setRole($role);
        $user->setNotificationChannel($channel);
        $user->setIsActive($active);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPasswordHash($hasher->hashPassword($user, 'Password123!'));
        $this->em->persist($user);
        $this->em->flush();
    }

    private function user(string $email): AppUser
    {
        $user = $this->em->getRepository(AppUser::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(AppUser::class, $user);

        return $user;
    }

    private function createCustomer(AppUser $createdBy): Customer
    {
        $customer = new Customer();
        $customer->setCreatedBy($createdBy);
        $customer->setFirstName('Sara');
        $customer->setLastName('El Amrani');
        $customer->setDateOfBirth(new \DateTimeImmutable('1992-05-14'));
        $customer->setNationalId('MA'.bin2hex(random_bytes(4)));
        $customer->setAddressLine1('10 Rue Atlas');
        $customer->setCity('Casablanca');
        $customer->setCountry('Morocco');
        $customer->setEmploymentStatus(Customer::EMPLOYED);
        $customer->setMonthlyIncome('12000.00');
        $customer->setMonthlyDebts('1500.00');
        $customer->setCreditScore(720);
        $this->em->persist($customer);
        $this->em->flush();

        return $customer;
    }

    private function createOffer(string $name): LoanOffer
    {
        $offer = new LoanOffer();
        $offer->setName($name);
        $offer->setSlug(strtolower(str_replace(' ', '-', $name)).'-'.bin2hex(random_bytes(3)));
        $offer->setType(LoanOffer::TYPE_PERSONAL);
        $offer->setAnnualInterestRate('7.50');
        $offer->setMinAmount('5000.00');
        $offer->setMaxAmount('200000.00');
        $offer->setMinTermMonths(6);
        $offer->setMaxTermMonths(60);
        $offer->setProcessingFeeRate('1.00');
        $offer->setProcessingFeeFixed('0.00');
        $offer->setMinMonthlyIncome('4000.00');
        $offer->setMaxDebtToIncomeRatio('40.00');
        $offer->setMinCreditScore(600);
        $offer->setMinAge(21);
        $offer->setEmploymentRequired(true);
        $offer->setIsActive(true);
        $this->em->persist($offer);
        $this->em->flush();

        return $offer;
    }

    private function login(string $email, string $ip = '127.0.0.1'): string
    {
        static $n = 0;
        ++$n;
        $ip = $ip === '127.0.0.1' ? '127.0.0.'.(($n % 200) + 1) : $ip;
        $this->json('POST', '/api/auth/login', ['email' => $email, 'password' => 'Password123!'], null, $ip);
        self::assertResponseIsSuccessful();

        return (string) $this->decode()['token'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(string $method, string $uri, array $payload, ?string $token = null, string $ip = '127.0.0.1'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $ip];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(): array
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }
}
