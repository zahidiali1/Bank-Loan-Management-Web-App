<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use App\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class NotificationReminderApiTest extends WebTestCase
{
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

    public function testPaymentDueRemindersAndOverdueAlertsAreCreatedOnce(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);

        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        $managerToken = $this->login('manager@bank.local');

        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '6000.00',
            'requestedTermMonths' => 6,
            'purpose' => 'Home renovation',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $applicationId = (string) $this->decode()['loanApplication']['id'];

        $this->json('POST', '/api/loan-applications/'.$applicationId.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/approve', ['comment' => 'Approved'], $managerToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);

        $loan = $this->decode()['loan'];
        $loanId = (string) $loan['id'];
        $loanRef = (string) $loan['reference'];
        $firstInstallment = $loan['installments'][0];
        $firstDue = (string) $firstInstallment['dueDate'];
        $firstInstallmentId = (string) $firstInstallment['id'];
        $secondDue = (string) $loan['installments'][1]['dueDate'];

        $console = new Application(static::$kernel);

        $reminderTester = new CommandTester($console->find('app:send-reminders'));
        self::assertSame(Command::INVALID, $reminderTester->execute(['--as-of' => 'not-a-date']));
        self::assertSame(Command::INVALID, $reminderTester->execute(['--days' => 'abc']));
        self::assertSame(Command::INVALID, $reminderTester->execute(['--days' => '61']));

        $reminderDate = (new \DateTimeImmutable($firstDue))->modify('-2 days')->format('Y-m-d');
        $exit = $reminderTester->execute(['--as-of' => $reminderDate, '--days' => '3']);
        self::assertSame(Command::SUCCESS, $exit);
        self::assertStringContainsString('1 installment(s) due within 3 day(s); 2 notification(s) created.', $this->plain($reminderTester->getDisplay()));

        // Running again does not duplicate the reminder.
        $reminderTester->execute(['--as-of' => $reminderDate, '--days' => '3']);
        self::assertStringContainsString('0 installment(s) due within 3 day(s); 0 notification(s) created.', $this->plain($reminderTester->getDisplay()));

        // The second installment is outside the window and was not reminded.
        $laterDate = (new \DateTimeImmutable($secondDue))->modify('-1 day')->format('Y-m-d');
        $reminderTester->execute(['--as-of' => $laterDate, '--days' => '3']);
        self::assertStringContainsString('1 installment(s) due within 3 day(s); 2 notification(s) created.', $this->plain($reminderTester->getDisplay()));
        self::assertStringContainsString('0 notification(s) created.', $this->runReminder($console, $laterDate, 3));

        $paymentDue = $this->em->getRepository(Notification::class)->findBy(['type' => Notification::TYPE_PAYMENT_DUE]);
        self::assertCount(4, $paymentDue);
        $dueRecipients = [];
        foreach ($paymentDue as $notification) {
            self::assertSame('Installment', $notification->getRelatedEntityType());
            self::assertSame('IN_APP', $notification->getChannel());
            self::assertFalse($notification->isRead());
            $dueRecipients[] = $notification->getRecipient()?->getEmail().':'.$notification->getRelatedEntityId()?->toRfc4122();
        }
        sort($dueRecipients);
        self::assertSame([
            'manager@bank.local:'.$firstInstallmentId,
            'manager@bank.local:'.$loan['installments'][1]['id'],
            'officer@bank.local:'.$firstInstallmentId,
            'officer@bank.local:'.$loan['installments'][1]['id'],
        ], $dueRecipients);

        // Officer sees the reminder in the in-app centre with a linkable related entity.
        $officerList = $this->notifications($officerToken, ['limit' => 50]);
        $dueItems = array_values(array_filter(
            $officerList['items'],
            static fn (array $item): bool => $item['type'] === Notification::TYPE_PAYMENT_DUE,
        ));
        self::assertCount(2, $dueItems);
        foreach ($dueItems as $item) {
            self::assertSame('Payment due soon', $item['title']);
            self::assertSame('Installment', $item['relatedEntityType']);
            self::assertStringContainsString($loanRef, $item['message']);
        }
        $firstDueItem = array_values(array_filter(
            $dueItems,
            static fn (array $item): bool => $item['relatedEntityId'] === $firstInstallmentId,
        ))[0];
        self::assertStringContainsString('due on '.$firstDue, $firstDueItem['message']);

        // Overdue detection creates one alert per installment and stays idempotent.
        $overdueTester = new CommandTester($console->find('app:check-overdue'));
        $overdueDate = (new \DateTimeImmutable($firstDue))->modify('+5 days')->format('Y-m-d');
        self::assertSame(Command::SUCCESS, $overdueTester->execute(['--as-of' => $overdueDate]));
        self::assertStringContainsString('1 loan(s), 1 installment(s) overdue; 2 notification(s) created.', $this->plain($overdueTester->getDisplay()));

        self::assertSame(Command::SUCCESS, $overdueTester->execute(['--as-of' => $overdueDate]));
        self::assertStringContainsString('1 loan(s), 1 installment(s) overdue; 0 notification(s) created.', $this->plain($overdueTester->getDisplay()));

        $overdue = $this->em->getRepository(Notification::class)->findBy(['type' => Notification::TYPE_INSTALLMENT_OVERDUE]);
        self::assertCount(2, $overdue);
        foreach ($overdue as $notification) {
            self::assertSame('Installment overdue', $notification->getTitle());
            self::assertSame('Installment', $notification->getRelatedEntityType());
            self::assertSame($firstInstallmentId, $notification->getRelatedEntityId()?->toRfc4122());
            self::assertStringContainsString($loanRef, $notification->getMessage());
            self::assertStringContainsString('overdue since '.$firstDue, $notification->getMessage());
            self::assertStringContainsString('5 day(s) overdue', $notification->getMessage());
        }

        $overdueItems = array_values(array_filter(
            $this->notifications($managerToken, ['limit' => 50])['items'],
            static fn (array $item): bool => $item['type'] === Notification::TYPE_INSTALLMENT_OVERDUE,
        ));
        self::assertCount(1, $overdueItems);
        self::assertSame($firstInstallmentId, $overdueItems[0]['relatedEntityId']);
        self::assertSame($loanId, $loanId);
    }

    private function plain(string $display): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $display));
    }

    private function runReminder(Application $console, string $asOf, int $days): string
    {
        $tester = new CommandTester($console->find('app:send-reminders'));
        $exit = $tester->execute(['--as-of' => $asOf, '--days' => (string) $days]);
        self::assertSame(Command::SUCCESS, $exit);

        return $this->plain($tester->getDisplay());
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

    private function createUser(string $email, string $role): void
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setRole($role);
        $user->setNotificationChannel(AppUser::NOTIFICATION_CHANNEL_IN_APP);
        $user->setIsActive(true);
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
