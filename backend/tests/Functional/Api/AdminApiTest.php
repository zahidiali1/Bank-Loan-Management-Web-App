<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\LoanOffer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private static int $loginSequence = 0;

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

    public function testAdminEndpointsRequireAdminRole(): void
    {
        $this->client->request('GET', '/api/admin/users');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/admin/loan-offers/export');
        self::assertResponseStatusCodeSame(403);

        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);

        $adminId = (string) $this->user('admin@bank.local')->getId();
        $officerId = (string) $this->user('officer@bank.local')->getId();

        foreach (['officer@bank.local', 'analyst@bank.local', 'manager@bank.local'] as $email) {
            $token = $this->login($email);
            $headers = $this->authHeaders($token);

            $this->client->request('GET', '/api/admin/users', server: $headers);
            self::assertResponseStatusCodeSame(403, 'List allowed for '.$email);

            $this->client->request('POST', '/api/admin/users', server: $headers + ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode([
                'email' => 'blocked@bank.local',
                'firstName' => 'Blocked',
                'lastName' => 'User',
                'role' => AppUser::ROLE_LOAN_OFFICER,
                'password' => 'StrongPass123!',
            ]));
            self::assertResponseStatusCodeSame(403, 'Create allowed for '.$email);

            $this->client->request('GET', '/api/admin/users/'.$adminId, server: $headers);
            self::assertResponseStatusCodeSame(403, 'Show allowed for '.$email);

            $this->client->request('PATCH', '/api/admin/users/'.$officerId, server: $headers + ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['firstName' => 'Blocked']));
            self::assertResponseStatusCodeSame(403, 'Update allowed for '.$email);

            $this->client->request('POST', '/api/admin/users/'.$officerId.'/activate', server: $headers);
            self::assertResponseStatusCodeSame(403, 'Activate allowed for '.$email);

            $this->client->request('POST', '/api/admin/users/'.$officerId.'/deactivate', server: $headers);
            self::assertResponseStatusCodeSame(403, 'Deactivate allowed for '.$email);

            $this->client->request('GET', '/api/admin/loan-offers/export', server: $headers);
            self::assertResponseStatusCodeSame(403, 'Export allowed for '.$email);
        }

        $adminToken = $this->login('admin@bank.local');
        $this->client->request('GET', '/api/admin/users', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/loan-offers/export', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
    }

    public function testAdminCanListShowAndFilterUsers(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN, 'Ada', 'Admin');
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER, 'Owen', 'Officer');
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST, 'Casey', 'Analyst');
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER, 'Morgan', 'Manager');
        $this->createUser('inactive@bank.local', AppUser::ROLE_LOAN_OFFICER, 'Ivy', 'Inactive', false);

        $adminToken = $this->login('admin@bank.local');
        $headers = $this->authHeaders($adminToken);
        $adminId = (string) $this->user('admin@bank.local')->getId();

        $this->client->request('GET', '/api/admin/users?page=1&limit=2', server: $headers);
        self::assertResponseIsSuccessful();
        $firstPage = $this->decode();
        self::assertCount(2, $firstPage['items']);
        self::assertSame(['page' => 1, 'limit' => 2, 'total' => 5, 'pages' => 3], $firstPage['pagination']);
        self::assertArrayNotHasKey('passwordHash', $firstPage['items'][0]);
        self::assertArrayNotHasKey('password', $firstPage['items'][0]);
        self::assertSame(
            ['id', 'email', 'firstName', 'lastName', 'fullName', 'phone', 'role', 'isActive', 'twoFactorEnabled', 'lastLoginAt', 'createdAt', 'updatedAt'],
            array_keys($firstPage['items'][0]),
        );

        $this->client->request('GET', '/api/admin/users?page=3&limit=2', server: $headers);
        self::assertResponseIsSuccessful();
        $lastPage = $this->decode();
        self::assertCount(1, $lastPage['items']);

        $this->client->request('GET', '/api/admin/users?role='.AppUser::ROLE_LOAN_OFFICER, server: $headers);
        self::assertResponseIsSuccessful();
        $officers = $this->decode();
        self::assertSame(2, $officers['pagination']['total']);
        self::assertSame(
            ['inactive@bank.local', 'officer@bank.local'],
            array_values(array_unique(array_map(static fn (array $u): string => (string) $u['email'], $officers['items']))),
        );

        $this->client->request('GET', '/api/admin/users?status=inactive', server: $headers);
        self::assertResponseIsSuccessful();
        $inactive = $this->decode();
        self::assertSame(1, $inactive['pagination']['total']);
        self::assertSame('inactive@bank.local', $inactive['items'][0]['email']);
        self::assertFalse($inactive['items'][0]['isActive']);

        $this->client->request('GET', '/api/admin/users?status=active', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(4, $this->decode()['pagination']['total']);

        $this->client->request('GET', '/api/admin/users?q=casey', server: $headers);
        self::assertResponseIsSuccessful();
        $search = $this->decode();
        self::assertSame(1, $search['pagination']['total']);
        self::assertSame('analyst@bank.local', $search['items'][0]['email']);

        $this->client->request('GET', '/api/admin/users?q=manager@bank&role='.AppUser::ROLE_CREDIT_ANALYST, server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->decode()['pagination']['total']);

        $this->client->request('GET', '/api/admin/users?role=ROLE_BOGUS', server: $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('role', $this->decode()['errors']);

        $this->client->request('GET', '/api/admin/users?status=paused', server: $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('status', $this->decode()['errors']);

        $this->client->request('GET', '/api/admin/users/'.$adminId, server: $headers);
        self::assertResponseIsSuccessful();
        $admin = $this->decode()['user'];
        self::assertSame('admin@bank.local', $admin['email']);
        self::assertNotNull($admin['lastLoginAt']);
        self::assertSame('Ada Admin', $admin['fullName']);

        $this->client->request('GET', '/api/admin/users/not-a-uuid', server: $headers);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/admin/users/0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b', server: $headers);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminCanCreateUpdateAndDeactivateUsersWithAuditTrail(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN, 'Ada', 'Admin');
        $adminToken = $this->login('admin@bank.local');
        $headers = $this->authHeaders($adminToken);
        $adminId = (string) $this->user('admin@bank.local')->getId();

        // Create validation.
        $this->json('POST', '/api/admin/users', [], $adminToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        foreach (['email', 'firstName', 'lastName', 'role', 'password'] as $field) {
            self::assertArrayHasKey($field, $errors, 'Missing validation for '.$field);
        }

        $invalidCases = [
            ['email' => 'not-an-email', 'field' => 'email'],
            ['email' => 'valid@bank.local', 'password' => 'short', 'field' => 'password'],
            ['email' => 'valid@bank.local', 'role' => 'ROLE_BOGUS', 'field' => 'role'],
            ['email' => 'valid@bank.local', 'firstName' => str_repeat('a', 101), 'field' => 'firstName'],
            ['email' => 'admin@bank.local', 'field' => 'email'],
        ];
        foreach ($invalidCases as $case) {
            $payload = array_merge([
                'email' => 'valid@bank.local',
                'firstName' => 'Valid',
                'lastName' => 'User',
                'role' => AppUser::ROLE_LOAN_OFFICER,
                'password' => 'StrongPass123!',
            ], $case);
            unset($payload['field']);
            $this->json('POST', '/api/admin/users', $payload, $adminToken);
            self::assertResponseStatusCodeSame(422, 'Expected validation failure for '.$case['field']);
            self::assertArrayHasKey($case['field'], $this->decode()['errors']);
        }

        // Create a user.
        $this->json('POST', '/api/admin/users', [
            'email' => 'New.Officer@Bank.Local',
            'firstName' => 'Nora',
            'lastName' => 'Officer',
            'role' => AppUser::ROLE_LOAN_OFFICER,
            'phone' => '+212600009999',
            'password' => 'StrongPass123!',
        ], $adminToken);
        self::assertResponseStatusCodeSame(201);
        $created = $this->decode()['user'];
        $newId = (string) $created['id'];
        self::assertSame('new.officer@bank.local', $created['email']);
        self::assertSame('Nora Officer', $created['fullName']);
        self::assertSame(AppUser::ROLE_LOAN_OFFICER, $created['role']);
        self::assertTrue($created['isActive']);
        self::assertSame('+212600009999', $created['phone']);
        self::assertArrayNotHasKey('passwordHash', $created);
        self::assertArrayNotHasKey('password', $created);

        $this->em->clear();
        $stored = $this->user('new.officer@bank.local');
        self::assertNotSame('StrongPass123!', $stored->getPassword());
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($stored, 'StrongPass123!'));

        // Audit trail for creation is written and the password hash is redacted.
        $this->client->request('GET', '/api/audit-logs?entityType=AppUser&action=CREATE&limit=100', server: $headers);
        self::assertResponseIsSuccessful();
        $auditResponse = $this->decode();
        $createEntry = null;
        foreach ($auditResponse['items'] as $item) {
            if ($item['entityId'] === $newId) {
                $createEntry = $item;
                break;
            }
        }
        self::assertIsArray($createEntry);
        self::assertSame('admin@bank.local', $createEntry['actor']['email']);
        self::assertSame('[REDACTED]', $createEntry['newValues']['passwordHash']);
        self::assertSame('new.officer@bank.local', $createEntry['newValues']['email']);

        // The new account can sign in.
        $newUserToken = $this->login('new.officer@bank.local', 'StrongPass123!');
        $this->client->request('GET', '/api/auth/me', server: $this->authHeaders($newUserToken));
        self::assertResponseIsSuccessful();

        // Update details and role.
        $this->json('PATCH', '/api/admin/users/'.$newId, [
            'firstName' => 'Nora Jane',
            'lastName' => 'Credit',
            'email' => 'nora.credit@bank.local',
            'phone' => '',
            'role' => AppUser::ROLE_CREDIT_ANALYST,
        ], $adminToken);
        self::assertResponseIsSuccessful();
        $updated = $this->decode()['user'];
        self::assertSame('Nora Jane Credit', $updated['fullName']);
        self::assertSame('nora.credit@bank.local', $updated['email']);
        self::assertNull($updated['phone']);
        self::assertSame(AppUser::ROLE_CREDIT_ANALYST, $updated['role']);

        $this->em->clear();
        self::assertSame(AppUser::ROLE_CREDIT_ANALYST, $this->user('nora.credit@bank.local')->getRole());

        // Duplicate email is rejected on update.
        $this->json('PATCH', '/api/admin/users/'.$newId, ['email' => 'admin@bank.local'], $adminToken);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['This email is already used.'], $this->decode()['errors']['email']);

        // Optional password reset on update.
        $this->json('PATCH', '/api/admin/users/'.$newId, ['password' => 'short'], $adminToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('password', $this->decode()['errors']);

        $this->json('PATCH', '/api/admin/users/'.$newId, ['password' => 'AnotherPass456!'], $adminToken);
        self::assertResponseIsSuccessful();

        // Old password no longer works, the new one does.
        $this->json('POST', '/api/auth/login', ['email' => 'nora.credit@bank.local', 'password' => 'StrongPass123!'], null, $this->nextIp());
        self::assertResponseStatusCodeSame(401);
        $this->login('nora.credit@bank.local', 'AnotherPass456!');

        // Self-role change and self-deactivation are blocked.
        $this->json('PATCH', '/api/admin/users/'.$adminId, ['role' => AppUser::ROLE_LOAN_OFFICER], $adminToken);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['You cannot change your own role.'], $this->decode()['errors']['role']);

        $this->json('POST', '/api/admin/users/'.$adminId.'/deactivate', [], $adminToken);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['You cannot deactivate your own account.'], $this->decode()['errors']['isActive']);

        $this->em->clear();
        self::assertSame(AppUser::ROLE_ADMIN, $this->user('admin@bank.local')->getRole());
        self::assertTrue($this->user('admin@bank.local')->isActive());

        // Another admin can be deactivated and reactivated.
        $this->createUser('admin2@bank.local', AppUser::ROLE_ADMIN);
        $admin2Id = (string) $this->user('admin2@bank.local')->getId();
        $this->json('POST', '/api/admin/users/'.$admin2Id.'/deactivate', [], $adminToken);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->decode()['user']['isActive']);
        $this->json('POST', '/api/admin/users/'.$admin2Id.'/activate', [], $adminToken);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->decode()['user']['isActive']);

        // Deactivated users cannot sign in and cannot use existing tokens.
        $activeToken = $this->login('nora.credit@bank.local', 'AnotherPass456!');
        $this->json('POST', '/api/admin/users/'.$newId.'/deactivate', [], $adminToken);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->decode()['user']['isActive']);

        $this->client->request('GET', '/api/auth/me', server: $this->authHeaders($activeToken));
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);

        $this->json('POST', '/api/auth/login', ['email' => 'nora.credit@bank.local', 'password' => 'AnotherPass456!'], null, $this->nextIp());
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/api/admin/users?status=inactive&q=nora', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);

        // Reactivated users can sign in again.
        $this->json('POST', '/api/admin/users/'.$newId.'/activate', [], $adminToken);
        self::assertResponseIsSuccessful();
        $this->login('nora.credit@bank.local', 'AnotherPass456!');

        // Update audit rows exist for the target account.
        $this->client->request('GET', '/api/audit-logs?entityType=AppUser&action=UPDATE&limit=100', server: $headers);
        self::assertResponseIsSuccessful();
        $updatedIds = array_column($this->decode()['items'], 'entityId');
        self::assertContains($newId, $updatedIds);

        $this->client->request('GET', '/api/admin/users/'.$newId, server: $headers);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/admin/users/0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b/deactivate', [], $adminToken);
        self::assertResponseStatusCodeSame(404);
        $this->json('POST', '/api/admin/users/bad-id/activate', [], $adminToken);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminLoanOffersExportCsv(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createOffer('Alpha Personal', 'alpha-personal', LoanOffer::TYPE_PERSONAL, true);
        $this->createOffer('=1+1 Beta', 'beta-formula', LoanOffer::TYPE_HOME, false);
        $this->createOffer('Gamma Auto', 'gamma-auto', LoanOffer::TYPE_AUTO, true);

        $adminToken = $this->login('admin@bank.local');
        $this->client->request('GET', '/api/admin/loan-offers/export', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();

        $response = $this->client->getResponse();
        self::assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertMatchesRegularExpression(
            '/^attachment; filename="loan-offers-export-\d{4}-\d{2}-\d{2}-\d{6}\.csv"$/',
            (string) $response->headers->get('Content-Disposition'),
        );
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $rows = $this->parseCsv((string) $response->getContent());
        self::assertSame(
            [
                'id', 'name', 'slug', 'type', 'currency', 'annualInterestRate', 'minAmount', 'maxAmount',
                'minTermMonths', 'maxTermMonths', 'processingFeeRate', 'processingFeeFixed', 'minMonthlyIncome',
                'maxDebtToIncomeRatio', 'minCreditScore', 'minAge', 'employmentRequired', 'collateralRequired',
                'isActive', 'createdAt', 'updatedAt',
            ],
            $rows[0],
        );
        self::assertCount(4, $rows);

        $bySlug = [];
        foreach (array_slice($rows, 1) as $row) {
            $bySlug[$row[2]] = $row;
        }
        self::assertArrayHasKey('alpha-personal', $bySlug);
        self::assertArrayHasKey('beta-formula', $bySlug);
        self::assertArrayHasKey('gamma-auto', $bySlug);

        $alpha = $bySlug['alpha-personal'];
        self::assertSame('Alpha Personal', $alpha[1]);
        self::assertSame('PERSONAL', $alpha[3]);
        self::assertSame('MAD', $alpha[4]);
        self::assertSame('7.50', $alpha[5]);
        self::assertSame('5000.00', $alpha[6]);
        self::assertSame('200000.00', $alpha[7]);
        self::assertSame('6', $alpha[8]);
        self::assertSame('60', $alpha[9]);
        self::assertSame('1.00', $alpha[10]);
        self::assertSame('0.00', $alpha[11]);
        self::assertSame('4000.00', $alpha[12]);
        self::assertSame('40.00', $alpha[13]);
        self::assertSame('600', $alpha[14]);
        self::assertSame('21', $alpha[15]);
        self::assertSame('yes', $alpha[16]);
        self::assertSame('no', $alpha[17]);
        self::assertSame('yes', $alpha[18]);

        // Spreadsheet formula text in a name is neutralised.
        self::assertSame("'=1+1 Beta", $bySlug['beta-formula'][1]);
        self::assertSame('no', $bySlug['beta-formula'][18]);
        self::assertSame('AUTO', $bySlug['gamma-auto'][3]);

        // Filters.
        $this->client->request('GET', '/api/admin/loan-offers/export?type=HOME', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
        $filtered = $this->parseCsv((string) $this->client->getResponse()->getContent());
        self::assertCount(2, $filtered);
        self::assertSame('beta-formula', $filtered[1][2]);

        $this->client->request('GET', '/api/admin/loan-offers/export?active=false', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->parseCsv((string) $this->client->getResponse()->getContent()));

        $this->client->request('GET', '/api/admin/loan-offers/export?q=gamma', server: $this->authHeaders($adminToken));
        self::assertResponseIsSuccessful();
        $searched = $this->parseCsv((string) $this->client->getResponse()->getContent());
        self::assertCount(2, $searched);
        self::assertSame('gamma-auto', $searched[1][2]);

        $this->client->request('GET', '/api/admin/loan-offers/export?type=BOGUS', server: $this->authHeaders($adminToken));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('type', $this->decode()['errors']);

        $this->client->request('GET', '/api/admin/loan-offers/export?active=maybe', server: $this->authHeaders($adminToken));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('active', $this->decode()['errors']);
    }

    private function createUser(
        string $email,
        string $role,
        string $firstName = 'Test',
        string $lastName = 'User',
        bool $active = true,
    ): void {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        $user->setRole($role);
        $user->setIsActive($active);
        /** @var UserPasswordHasherInterface $hasher */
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

    private function createOffer(string $name, string $slug, string $type, bool $active): void
    {
        $offer = new LoanOffer();
        $offer->setName($name);
        $offer->setSlug($slug);
        $offer->setType($type);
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
        $offer->setCollateralRequired(false);
        $offer->setIsActive($active);
        $this->em->persist($offer);
        $this->em->flush();
    }

    private function login(string $email, string $password = 'Password123!'): string
    {
        $this->json('POST', '/api/auth/login', ['email' => $email, 'password' => $password], null, $this->nextIp());
        self::assertResponseIsSuccessful();

        return (string) $this->decode()['token'];
    }

    private function nextIp(): string
    {
        ++self::$loginSequence;

        return '10.'.intdiv(self::$loginSequence, 60000).'.'.intdiv(self::$loginSequence % 60000, 250).'.'.((self::$loginSequence % 250) + 1);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(string $method, string $uri, array $payload, ?string $token = null, ?string $ip = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        if ($ip !== null) {
            $server['REMOTE_ADDR'] = $ip;
        }
        $this->client->request($method, $uri, server: $server, content: (string) json_encode($payload));
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(string $token): array
    {
        return [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ACCEPT' => 'application/json',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data, 'Response body is not valid JSON: '.(string) $this->client->getResponse()->getContent());

        return $data;
    }

    /**
     * @return list<list<string>>
     */
    private function parseCsv(string $content): array
    {
        self::assertStringStartsWith("\xEF\xBB\xBF", $content);
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, substr($content, 3));
        rewind($stream);
        $rows = [];
        while (false !== ($row = fgetcsv($stream, 0, ',', '"', ''))) {
            $rows[] = array_map(static fn (?string $cell): string => (string) $cell, $row);
        }
        fclose($stream);

        return $rows;
    }
}
