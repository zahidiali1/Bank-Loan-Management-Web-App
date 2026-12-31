<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuditLogApiTest extends WebTestCase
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

    public function testAuditLogRequiresManagerOrAdminRole(): void
    {
        $this->client->request('GET', '/api/audit-logs');
        self::assertResponseStatusCodeSame(403);

        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);

        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        foreach ([$officerToken, $analystToken] as $token) {
            $this->client->request('GET', '/api/audit-logs', server: $this->authHeaders($token));
            self::assertResponseStatusCodeSame(403);
        }

        $managerToken = $this->login('manager@bank.local');
        $this->client->request('GET', '/api/audit-logs', server: $this->authHeaders($managerToken));
        self::assertResponseIsSuccessful();
        $data = $this->decode();
        self::assertArrayHasKey('items', $data);
        self::assertArrayHasKey('filterOptions', $data);
        self::assertArrayHasKey('actions', $data['filterOptions']);
        self::assertArrayHasKey('entityTypes', $data['filterOptions']);
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 7, 'pages' => 1], $data['pagination']);

        // Each successful sign-in writes one LOGIN row, including the manager's own.
        $loginList = $this->getJson('/api/audit-logs?action=LOGIN&limit=50', $managerToken);
        self::assertSame(3, $loginList['pagination']['total']);
        $loginEmails = [];
        foreach ($loginList['items'] as $item) {
            self::assertSame('LOGIN', $item['action']);
            self::assertSame('AppUser', $item['entityType']);
            self::assertNull($item['oldValues']);
            self::assertNull($item['newValues']);
            self::assertNotNull($item['actor']);
            self::assertNotNull($item['ipAddress']);
            self::assertNotFalse(filter_var($item['ipAddress'], FILTER_VALIDATE_IP));
            self::assertSame('AuditTest/1.0', $item['userAgent']);
            $loginEmails[] = $item['actor']['email'];
        }
        sort($loginEmails);
        self::assertSame(['analyst@bank.local', 'manager@bank.local', 'officer@bank.local'], $loginEmails);

        $adminToken = $this->login('admin@bank.local');
        $this->client->request('GET', '/api/audit-logs', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
    }

    public function testBusinessActionsWriteAuditTrailWithActorsAndRedaction(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $offer = $this->createOffer('Personal Flex');
        $officer = $this->user('officer@bank.local');
        $analyst = $this->user('analyst@bank.local');
        $manager = $this->user('manager@bank.local');

        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        $managerToken = $this->login('manager@bank.local');

        // Customer create, update and archive.
        $this->json('POST', '/api/customers', [
            'firstName' => 'Sara',
            'lastName' => 'El Amrani',
            'email' => 'sara@example.com',
            'phone' => '+212600000001',
            'dateOfBirth' => '1990-05-14',
            'nationalId' => 'MA12345678',
            'addressLine1' => '10 Rue Atlas',
            'city' => 'Casablanca',
            'country' => 'Morocco',
            'employmentStatus' => 'EMPLOYED',
            'employerName' => 'Atlas Corp',
            'monthlyIncome' => '12000.00',
            'monthlyDebts' => '1500.00',
            'creditScore' => 720,
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $customerId = (string) $this->decode()['customer']['id'];

        $this->json('PUT', '/api/customers/'.$customerId, [
            'city' => 'Rabat',
            'monthlyIncome' => '15000.00',
        ], $officerToken);
        self::assertResponseIsSuccessful();

        // Application lifecycle through approval and disbursement (customer must stay active).
        $this->json('POST', '/api/loan-applications', [
            'customerId' => $customerId,
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '12000.00',
            'requestedTermMonths' => 12,
            'purpose' => 'Home renovation',
            'currency' => 'MAD',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $application = $this->decode()['loanApplication'];
        $applicationId = (string) $application['id'];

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

        // Repayment recording.
        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '500.00',
            'method' => 'CASH',
            'note' => 'First payment',
        ], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $repaymentId = (string) $this->decode()['repayment']['id'];

        $this->json('POST', '/api/customers/'.$customerId.'/archive', [], $managerToken);
        self::assertResponseIsSuccessful();

        // Enabling email 2FA is audited as an account change; the emailed code and its hash are not.
        $this->json('POST', '/api/account/2fa/enable/request', ['password' => 'Password123!'], $officerToken, '10.88.0.1');
        self::assertResponseIsSuccessful();
        $twoFactorCode = $this->latestEmailCode('officer@bank.local');
        $this->json('POST', '/api/account/2fa/enable/confirm', ['code' => $twoFactorCode], $officerToken, '10.88.0.2');
        self::assertResponseIsSuccessful();
        $codeHash = (string) $this->em->getConnection()->fetchOne(
            "SELECT code_hash FROM two_factor_challenge WHERE purpose = 'ENABLE' ORDER BY created_at DESC LIMIT 1",
        );
        self::assertNotSame('', $codeHash);
        self::assertStringNotContainsString($twoFactorCode, $codeHash);

        $this->client->request('GET', '/api/audit-logs?limit=100', server: $this->authHeaders($managerToken));
        self::assertResponseIsSuccessful();
        $raw = (string) $this->client->getResponse()->getContent();
        $data = $this->decode();
        $items = $data['items'];
        self::assertIsArray($items);

        // Newest first, with the id as a deterministic tie-breaker.
        $sorted = $items;
        usort($sorted, static function (array $a, array $b): int {
            return strcmp((string) $b['createdAt'], (string) $a['createdAt'])
                ?: strcmp((string) $b['id'], (string) $a['id']);
        });
        self::assertSame(
            array_column($sorted, 'id'),
            array_column($items, 'id'),
        );

        $customerCreates = $this->filterItems($items, 'CREATE', 'Customer');
        self::assertCount(1, $customerCreates);
        $created = $customerCreates[0];
        self::assertSame($customerId, $created['entityId']);
        self::assertSame('officer@bank.local', $created['actor']['email']);
        self::assertSame('Sara', $created['newValues']['firstName']);
        self::assertSame('Casablanca', $created['newValues']['city']);
        self::assertSame((string) $officer->getId(), $created['newValues']['createdBy']);
        self::assertNull($created['oldValues']);
        self::assertSame('AuditTest/1.0', $created['userAgent']);

        $customerUpdates = $this->filterItems($items, 'UPDATE', 'Customer');
        self::assertCount(1, $customerUpdates);
        $updated = $customerUpdates[0];
        self::assertSame($customerId, $updated['entityId']);
        self::assertSame('officer@bank.local', $updated['actor']['email']);
        self::assertSame('Casablanca', $updated['oldValues']['city']);
        self::assertSame('Rabat', $updated['newValues']['city']);
        self::assertSame(0, bccomp('12000.00', (string) $updated['oldValues']['monthlyIncome'], 2));
        self::assertSame(0, bccomp('15000.00', (string) $updated['newValues']['monthlyIncome'], 2));
        self::assertArrayNotHasKey('updatedAt', $updated['oldValues']);
        self::assertArrayNotHasKey('updatedAt', $updated['newValues']);

        $customerStatus = $this->filterItems($items, 'STATUS_CHANGE', 'Customer');
        self::assertCount(1, $customerStatus);
        self::assertSame('ACTIVE', $customerStatus[0]['oldValues']['status']);
        self::assertSame('ARCHIVED', $customerStatus[0]['newValues']['status']);
        self::assertSame('manager@bank.local', $customerStatus[0]['actor']['email']);

        $applicationCreates = $this->filterItems($items, 'CREATE', 'LoanApplication');
        self::assertCount(1, $applicationCreates);
        self::assertSame($applicationId, $applicationCreates[0]['entityId']);
        self::assertSame('officer@bank.local', $applicationCreates[0]['actor']['email']);
        self::assertSame('DRAFT', $applicationCreates[0]['newValues']['status']);
        self::assertSame(0, bccomp('12000.00', (string) $applicationCreates[0]['newValues']['requestedAmount'], 2));
        self::assertNull($applicationCreates[0]['oldValues']);

        $applicationTransitions = [];
        foreach ($this->filterItems($items, 'STATUS_CHANGE', 'LoanApplication') as $row) {
            self::assertSame($applicationId, $row['entityId']);
            $applicationTransitions[$row['oldValues']['status'].'>'.$row['newValues']['status']] = $row['actor']['email'];
        }
        // Rows are returned newest first.
        self::assertSame([
            'APPROVED>DISBURSED' => 'manager@bank.local',
            'UNDER_REVIEW>APPROVED' => 'manager@bank.local',
            'SUBMITTED>UNDER_REVIEW' => 'analyst@bank.local',
            'DRAFT>SUBMITTED' => 'officer@bank.local',
        ], $applicationTransitions);

        $disbursements = $this->filterItems($items, 'DISBURSE', 'Loan');
        self::assertCount(1, $disbursements);
        self::assertSame($loanId, $disbursements[0]['entityId']);
        self::assertSame('manager@bank.local', $disbursements[0]['actor']['email']);
        self::assertSame(0, bccomp('12000.00', (string) $disbursements[0]['newValues']['principalAmount'], 2));
        self::assertSame('ACTIVE', $disbursements[0]['newValues']['status']);
        self::assertSame($applicationId, $disbursements[0]['newValues']['application']);
        self::assertStringStartsWith('LN-', (string) $disbursements[0]['newValues']['reference']);
        self::assertNull($disbursements[0]['oldValues']);

        $repayments = $this->filterItems($items, 'REPAYMENT', 'Repayment');
        self::assertCount(1, $repayments);
        self::assertSame($repaymentId, $repayments[0]['entityId']);
        self::assertSame('manager@bank.local', $repayments[0]['actor']['email']);
        self::assertSame(0, bccomp('500.00', (string) $repayments[0]['newValues']['amount'], 2));
        self::assertSame('CASH', $repayments[0]['newValues']['method']);
        self::assertSame($loanId, $repayments[0]['newValues']['loan']);
        self::assertNull($repayments[0]['oldValues']);

        // The repayment update on the loan is captured as a field-level UPDATE.
        $loanUpdates = $this->filterItems($items, 'UPDATE', 'Loan');
        self::assertNotEmpty($loanUpdates);
        $loanUpdate = $loanUpdates[0];
        self::assertSame($loanId, $loanUpdate['entityId']);
        self::assertSame('manager@bank.local', $loanUpdate['actor']['email']);
        self::assertArrayHasKey('outstandingPrincipal', $loanUpdate['oldValues']);
        self::assertArrayHasKey('outstandingPrincipal', $loanUpdate['newValues']);
        self::assertNotSame($loanUpdate['oldValues']['outstandingPrincipal'], $loanUpdate['newValues']['outstandingPrincipal']);
        self::assertArrayNotHasKey('updatedAt', $loanUpdate['oldValues']);

        // Internal rows must not flood the trail.
        foreach ($items as $item) {
            self::assertNotContains($item['entityType'], ['Installment', 'Notification', 'RepaymentAllocation', 'AuditLog', 'TwoFactorChallenge']);
        }

        // Account rows redact password hashes and never expose verification-code hashes.
        $userCreates = $this->filterItems($items, 'CREATE', 'AppUser');
        self::assertCount(4, $userCreates);
        foreach ($userCreates as $row) {
            self::assertSame('[REDACTED]', $row['newValues']['passwordHash']);
            self::assertNull($row['actor']);
        }
        self::assertStringNotContainsString((string) $officer->getPassword(), $raw);
        self::assertStringNotContainsString((string) $analyst->getPassword(), $raw);
        self::assertStringNotContainsString((string) $manager->getPassword(), $raw);

        $twoFactorRows = array_values(array_filter(
            $items,
            static fn (array $row): bool => $row['action'] === 'UPDATE'
                && $row['entityType'] === 'AppUser'
                && $row['entityId'] === (string) $officer->getId()
                && is_array($row['newValues'])
                && array_key_exists('isTwoFactorEnabled', $row['newValues']),
        ));
        self::assertCount(1, $twoFactorRows);
        self::assertFalse($twoFactorRows[0]['oldValues']['isTwoFactorEnabled']);
        self::assertTrue($twoFactorRows[0]['newValues']['isTwoFactorEnabled']);
        self::assertSame('officer@bank.local', $twoFactorRows[0]['actor']['email']);
        self::assertArrayNotHasKey('codeHash', $twoFactorRows[0]['newValues']);

        $storedSnapshots = implode("\n", $this->em->getConnection()->fetchFirstColumn('SELECT new_values FROM audit_log'));
        self::assertStringNotContainsString($codeHash, $raw);
        self::assertStringNotContainsString($codeHash, $storedSnapshots);
        self::assertStringNotContainsString((string) $officer->getPassword(), $storedSnapshots);

        // No LOGIN row was duplicated by the lastLoginAt update itself.
        $logins = $this->filterItems($items, 'LOGIN', 'AppUser');
        self::assertCount(3, $logins);

        self::assertNotEmpty($data['filterOptions']['actions']);
        self::assertContains('LOGIN', $data['filterOptions']['actions']);
        self::assertContains('DISBURSE', $data['filterOptions']['actions']);
        self::assertContains('Customer', $data['filterOptions']['entityTypes']);
        self::assertContains('LoanApplication', $data['filterOptions']['entityTypes']);
    }

    public function testFiltersPaginationValidationAndAppendOnlyEndpoints(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $officer = $this->user('officer@bank.local');
        $manager = $this->user('manager@bank.local');

        $officerToken = $this->login('officer@bank.local');
        $managerToken = $this->login('manager@bank.local');

        $this->json('POST', '/api/customers', [
            'firstName' => 'Youssef',
            'lastName' => 'Bennani',
            'dateOfBirth' => '1988-02-03',
            'nationalId' => 'MA87654321',
            'addressLine1' => '5 Avenue Hassan II',
            'city' => 'Rabat',
            'country' => 'Morocco',
            'employmentStatus' => 'SELF_EMPLOYED',
            'monthlyIncome' => '9000.00',
            'monthlyDebts' => '500.00',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $customerId = (string) $this->decode()['customer']['id'];

        $this->json('PUT', '/api/customers/'.$customerId, ['city' => 'Marrakech'], $managerToken);
        self::assertResponseIsSuccessful();

        // action filter
        $logins = $this->getJson('/api/audit-logs?action=LOGIN', $managerToken);
        self::assertSame(2, $logins['pagination']['total']);
        foreach ($logins['items'] as $item) {
            self::assertSame('LOGIN', $item['action']);
        }

        // entityType filter
        $customerRows = $this->getJson('/api/audit-logs?entityType=Customer', $managerToken);
        self::assertSame(2, $customerRows['pagination']['total']);
        self::assertSame(['UPDATE', 'CREATE'], array_column($customerRows['items'], 'action'));
        self::assertContains('Customer', $customerRows['filterOptions']['entityTypes']);
        self::assertContains('AppUser', $customerRows['filterOptions']['entityTypes']);

        // free-text search across actor and entity fields
        $byActor = $this->getJson('/api/audit-logs?q='.rawurlencode('officer@bank.local'), $managerToken);
        self::assertSame(2, $byActor['pagination']['total']);
        foreach ($byActor['items'] as $item) {
            self::assertSame((string) $officer->getId(), $item['actor']['id']);
            self::assertSame('officer@bank.local', $item['actor']['email']);
        }
        $byEntityId = $this->getJson('/api/audit-logs?q='.rawurlencode($customerId), $managerToken);
        self::assertSame(2, $byEntityId['pagination']['total']);
        foreach ($byEntityId['items'] as $item) {
            self::assertSame($customerId, $item['entityId']);
        }
        $byAction = $this->getJson('/api/audit-logs?q=status_change', $managerToken);
        self::assertSame(0, $byAction['pagination']['total']);

        // actorId filter
        $byActorId = $this->getJson('/api/audit-logs?actorId='.$officer->getId(), $managerToken);
        self::assertSame(2, $byActorId['pagination']['total']);
        foreach ($byActorId['items'] as $item) {
            self::assertSame((string) $officer->getId(), $item['actor']['id']);
        }

        // date range filters (inclusive calendar days)
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $all = $this->getJson('/api/audit-logs?limit=100', $managerToken);
        $allTotal = $all['pagination']['total'];
        self::assertSame(6, $allTotal);

        $todayRows = $this->getJson('/api/audit-logs?from='.$today.'&to='.$today.'&limit=100', $managerToken);
        self::assertSame($allTotal, $todayRows['pagination']['total']);
        $futureRows = $this->getJson('/api/audit-logs?from='.$tomorrow, $managerToken);
        self::assertSame(0, $futureRows['pagination']['total']);
        self::assertSame([], $futureRows['items']);
        $pastRows = $this->getJson('/api/audit-logs?to='.$yesterday, $managerToken);
        self::assertSame(0, $pastRows['pagination']['total']);
        $bounded = $this->getJson('/api/audit-logs?from='.$today.'&to='.$tomorrow, $managerToken);
        self::assertSame($allTotal, $bounded['pagination']['total']);

        // validation errors
        $badFrom = $this->getJson('/api/audit-logs?from=2026-13-40', $managerToken, 422);
        self::assertArrayHasKey('from', $badFrom['errors']);
        $badTo = $this->getJson('/api/audit-logs?to=31-12-2026', $managerToken, 422);
        self::assertArrayHasKey('to', $badTo['errors']);
        $badActor = $this->getJson('/api/audit-logs?actorId=not-a-uuid', $managerToken, 422);
        self::assertArrayHasKey('actorId', $badActor['errors']);

        // pagination
        $pageOne = $this->getJson('/api/audit-logs?limit=2&page=1', $managerToken);
        self::assertSame(['page' => 1, 'limit' => 2, 'total' => $allTotal, 'pages' => 3], $pageOne['pagination']);
        self::assertCount(2, $pageOne['items']);
        $pageTwo = $this->getJson('/api/audit-logs?limit=2&page=2', $managerToken);
        self::assertSame(2, $pageTwo['pagination']['page']);
        self::assertCount(2, $pageTwo['items']);
        self::assertSame([], array_intersect(
            array_column($pageOne['items'], 'id'),
            array_column($pageTwo['items'], 'id'),
        ));
        self::assertSame(
            array_slice(array_column($all['items'], 'id'), 0, 4),
            array_merge(array_column($pageOne['items'], 'id'), array_column($pageTwo['items'], 'id')),
        );
        $clamped = $this->getJson('/api/audit-logs?limit=999', $managerToken);
        self::assertSame(100, $clamped['pagination']['limit']);

        // the audit log is append-only: no write endpoints exist
        $this->json('POST', '/api/audit-logs', ['action' => 'CREATE'], $managerToken);
        self::assertResponseStatusCodeSame(405);
        $this->client->request('DELETE', '/api/audit-logs/'.$pageOne['items'][0]['id'], server: $this->authHeaders($managerToken));
        self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405]);
        $this->client->request('PATCH', '/api/audit-logs/'.$pageOne['items'][0]['id'], server: $this->authHeaders($managerToken));
        self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405]);
        $after = $this->getJson('/api/audit-logs?limit=100', $managerToken);
        self::assertSame($allTotal, $after['pagination']['total']);
        self::assertSame(array_column($all['items'], 'id'), array_column($after['items'], 'id'));

        // manager filter works; another manager's row count remains scoped correctly
        $managerLogins = $this->getJson('/api/audit-logs?action=LOGIN&actorId='.$manager->getId(), $managerToken);
        self::assertSame(1, $managerLogins['pagination']['total']);
        self::assertSame('manager@bank.local', $managerLogins['items'][0]['actor']['email']);
    }

    private function latestEmailCode(string $recipient): string
    {
        $messages = self::getMailerMessages();
        self::assertNotEmpty($messages, 'Expected a two-factor verification email to be sent.');
        $email = $messages[array_key_last($messages)];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($recipient, $email->getTo()[0]->getAddress());
        $text = (string) $email->getTextBody();
        self::assertSame(1, preg_match('/\b(\d{6})\b/', $text, $matches));

        return $matches[1];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function filterItems(array $items, string $action, string $entityType): array
    {
        return array_values(array_filter(
            $items,
            static fn (array $row): bool => $row['action'] === $action && $row['entityType'] === $entityType,
        ));
    }

    private function createUser(string $email, string $role): void
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setRole($role);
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
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_USER_AGENT' => 'AuditTest/1.0',
            'REMOTE_ADDR' => $ip,
        ];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(string $uri, string $token, int $expectedStatus = 200): array
    {
        $this->client->request('GET', $uri, server: $this->authHeaders($token));
        self::assertResponseStatusCodeSame($expectedStatus);

        return $this->decode();
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(string $token): array
    {
        return [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_USER_AGENT' => 'AuditTest/1.0',
        ];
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
