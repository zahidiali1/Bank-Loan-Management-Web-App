<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DatabaseAdminApiTest extends WebTestCase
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

    public function testDatabaseWorkspaceRequiresAdmin(): void
    {
        $this->client->request('GET', '/api/admin/database/tables');
        self::assertResponseStatusCodeSame(403);

        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local');
        $headers = $this->authHeaders($token);

        $this->client->request('GET', '/api/admin/database/tables', server: $headers);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/api/admin/database/sql', server: $headers + ['CONTENT_TYPE' => 'application/json'], content: '{"sql":"SELECT 1"}');
        self::assertResponseStatusCodeSame(403);
    }

    public function testListsRealTablesColumnsAndRows(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN, 'Ada', 'Admin');
        $token = $this->login('admin@bank.local');
        $headers = $this->authHeaders($token);

        $this->client->request('GET', '/api/admin/database/tables', server: $headers);
        self::assertResponseIsSuccessful();
        $tables = $this->decode()['items'];
        $byName = array_column($tables, null, 'name');

        foreach (['app_user', 'customer', 'loan_offer', 'audit_log'] as $expected) {
            self::assertArrayHasKey($expected, $byName, "Table $expected missing from browser.");
        }
        self::assertSame(['id'], $byName['app_user']['primaryKey']);
        self::assertGreaterThanOrEqual(1, $byName['app_user']['rowCount']);

        $this->client->request('GET', '/api/admin/database/tables/app_user', server: $headers);
        self::assertResponseIsSuccessful();
        $table = $this->decode()['table'];
        self::assertSame('app_user', $table['name']);
        $columns = array_column($table['columns'], null, 'name');
        // PostgreSQL reports uuid columns as guid; SQLite stores them as binary blobs.
        self::assertContains($columns['id']['category'], ['uuid', 'binary']);
        self::assertTrue($columns['id']['primaryKey']);
        self::assertSame('string', $columns['email']['category']);
        self::assertSame('boolean', $columns['is_active']['category']);
        self::assertSame('datetime', $columns['created_at']['category']);
        self::assertTrue($columns['password_hash']['hasDefault'] === false);

        $this->client->request('GET', '/api/admin/database/tables/app_user/rows?limit=5', server: $headers);
        self::assertResponseIsSuccessful();
        $rows = $this->decode();
        self::assertContains('email', $rows['columns']);
        self::assertGreaterThanOrEqual(1, $rows['total']);
        self::assertCount(1, $rows['items']);
        self::assertSame('id', $rows['sortBy']);
        self::assertSame('desc', $rows['sortDir']);
        self::assertArrayHasKey('email', $rows['items'][0]);
        self::assertArrayNotHasKey('password', $rows['items'][0]);

        // Search across every column.
        $this->client->request('GET', '/api/admin/database/tables/app_user/rows?q=admin@bank', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['total']);

        // An unknown table is 404; an unknown sort column falls back to the primary key.
        $this->client->request('GET', '/api/admin/database/tables/no_such_table/rows', server: $headers);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/admin/database/tables/app_user/rows?sortBy=not_a_column', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame('id', $this->decode()['sortBy']);

        $this->client->request('GET', '/api/admin/database/tables/app_user/rows?sortDir=sideways', server: $headers);
        self::assertResponseStatusCodeSame(422);
    }

    public function testGenericRowCrudLifecycleAndAuditTrail(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $token = $this->login('admin@bank.local');
        $headers = $this->authHeaders($token);
        $connection = $this->em->getConnection();

        $connection->executeStatement(
            'CREATE TABLE db_browser_demo (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                label VARCHAR(120) NOT NULL,
                active BOOLEAN NOT NULL DEFAULT 1,
                score NUMERIC(10,2),
                born DATE,
                seen_at DATETIME
            )',
        );

        try {
            // Create with type coercion.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows', [
                'values' => [
                    'label' => 'Alpha',
                    'active' => true,
                    'score' => '12.50',
                    'born' => '2027-01-02',
                    'seen_at' => '2027-01-02T10:20:30',
                ],
            ], $token);
            self::assertResponseStatusCodeSame(201);
            $created = $this->decode()['row'];
            $id = $created['id'];
            self::assertSame('Alpha', $created['label']);
            self::assertContains($created['active'], [1, true, '1']);
            self::assertEqualsWithDelta(12.5, (float) $created['score'], 0.001);
            self::assertSame('2027-01-02', substr((string) $created['born'], 0, 10));

            // Search finds it.
            $this->client->request('GET', '/api/admin/database/tables/db_browser_demo/rows?q=Alpha', server: $headers);
            self::assertSame(1, $this->decode()['total']);

            // Missing required column is a validation error.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows', [
                'values' => ['active' => true],
            ], $token);
            self::assertResponseStatusCodeSame(422);
            self::assertArrayHasKey('form', $this->decode()['errors']);

            // Invalid date is rejected.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows', [
                'values' => ['label' => 'Bad', 'born' => '02/01/2027'],
            ], $token);
            self::assertResponseStatusCodeSame(422);

            // Update.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows/update', [
                'primaryKey' => ['id' => $id],
                'values' => ['label' => 'Beta', 'score' => '99.00'],
            ], $token);
            self::assertResponseIsSuccessful();
            $updated = $this->decode()['row'];
            self::assertSame('Beta', $updated['label']);
            self::assertEqualsWithDelta(99.0, (float) $updated['score'], 0.001);

            // Update on a missing row fails.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows/update', [
                'primaryKey' => ['id' => 999999],
                'values' => ['label' => 'Ghost'],
            ], $token);
            self::assertResponseStatusCodeSame(422);

            // Delete.
            $this->json('POST', '/api/admin/database/tables/db_browser_demo/rows/delete', [
                'primaryKey' => ['id' => $id],
            ], $token);
            self::assertResponseIsSuccessful();
            $this->client->request('GET', '/api/admin/database/tables/db_browser_demo/rows', server: $headers);
            self::assertSame(0, $this->decode()['total']);

            // Audit trail recorded the generic mutations.
            $this->client->request(
                'GET',
                '/api/audit-logs?entityType=db_browser_demo&limit=100',
                server: $headers,
            );
            self::assertResponseIsSuccessful();
            $actions = array_column($this->decode()['items'], 'action');
            self::assertContains('CREATE', $actions);
            self::assertContains('UPDATE', $actions);
            self::assertContains('DELETE', $actions);
        } finally {
            $connection->executeStatement('DROP TABLE IF EXISTS db_browser_demo');
        }
    }

    public function testAdminCanCreateTablesAndAddColumns(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $token = $this->login('admin@bank.local');
        $headers = $this->authHeaders($token);
        $connection = $this->em->getConnection();

        try {
            // Create a table with an auto-increment primary key and typed columns.
            $this->json('POST', '/api/admin/database/tables', [
                'name' => 'widgets',
                'idType' => 'serial',
                'columns' => [
                    ['name' => 'title', 'type' => 'string', 'nullable' => false],
                    ['name' => 'score', 'type' => 'decimal', 'nullable' => true],
                    ['name' => 'active', 'type' => 'boolean', 'nullable' => false],
                    ['name' => 'meta', 'type' => 'json', 'nullable' => true],
                ],
            ], $token);
            self::assertResponseStatusCodeSame(201);
            $createdTable = $this->decode()['table'];
            self::assertSame('widgets', $createdTable['name']);
            self::assertSame(['id'], $createdTable['primaryKey']);
            $createdColumns = array_column($createdTable['columns'], 'name');
            self::assertContains('id', $createdColumns);
            self::assertContains('title', $createdColumns);
            self::assertContains('meta', $createdColumns);

            $this->client->request('GET', '/api/admin/database/tables', server: $headers);
            $tableNames = array_column($this->decode()['items'], 'name');
            self::assertContains('widgets', $tableNames);

            // Rows can be inserted without supplying the generated id.
            $this->json('POST', '/api/admin/database/tables/widgets/rows', [
                'values' => ['title' => 'W1', 'score' => '3.50', 'active' => true, 'meta' => '{"a":1}'],
            ], $token);
            self::assertResponseStatusCodeSame(201);
            $widgetId = $this->decode()['row']['id'];
            self::assertNotNull($widgetId);

            // Add a nullable column.
            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'code',
                'type' => 'string',
                'nullable' => true,
            ], $token);
            self::assertResponseStatusCodeSame(201);
            self::assertContains('code', array_column($this->decode()['table']['columns'], 'name'));

            // Add a NOT NULL column with a constant default; existing rows receive it.
            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'rank',
                'type' => 'integer',
                'nullable' => false,
                'default' => '0',
            ], $token);
            self::assertResponseStatusCodeSame(201);

            $this->client->request('GET', '/api/admin/database/tables/widgets/rows', server: $headers);
            $rows = $this->decode()['items'];
            self::assertCount(1, $rows);
            self::assertSame('W1', $rows[0]['title']);
            self::assertEqualsWithDelta(3.5, (float) $rows[0]['score'], 0.001);
            self::assertEqualsWithDelta(0, (float) $rows[0]['rank'], 0.001);

            // Validation failures.
            $this->json('POST', '/api/admin/database/tables', [
                'name' => 'widgets',
                'columns' => [],
            ], $token);
            self::assertResponseStatusCodeSame(422);
            self::assertArrayHasKey('form', $this->decode()['errors']);

            $this->json('POST', '/api/admin/database/tables', [
                'name' => 'bad-name!',
                'columns' => [],
            ], $token);
            self::assertResponseStatusCodeSame(422);

            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'title',
                'type' => 'string',
            ], $token);
            self::assertResponseStatusCodeSame(422);

            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'weird',
                'type' => 'not-a-type',
            ], $token);
            self::assertResponseStatusCodeSame(422);

            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'code',
                'type' => 'text',
            ], $token);
            self::assertResponseStatusCodeSame(422);

            $this->json('POST', '/api/admin/database/tables/widgets/columns', [
                'name' => 'mandatory',
                'type' => 'text',
                'nullable' => false,
            ], $token);
            self::assertResponseStatusCodeSame(422);

            // A UUID-primary-key table accepts a caller-supplied id.
            $this->json('POST', '/api/admin/database/tables', [
                'name' => 'widgets_uuid',
                'idType' => 'uuid',
                'columns' => [['name' => 'label', 'type' => 'text', 'nullable' => false]],
            ], $token);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(['id'], $this->decode()['table']['primaryKey']);

            $this->json('POST', '/api/admin/database/tables/widgets_uuid/rows', [
                'values' => ['id' => '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b', 'label' => 'U1'],
            ], $token);
            self::assertResponseStatusCodeSame(201);

            // DDL is audited.
            $this->client->request(
                'GET',
                '/api/audit-logs?entityType=DatabaseTable&limit=20',
                server: $headers,
            );
            self::assertResponseIsSuccessful();
            self::assertNotEmpty($this->decode()['items']);

            $this->client->request(
                'GET',
                '/api/audit-logs?entityType=DatabaseColumn&limit=20',
                server: $headers,
            );
            self::assertResponseIsSuccessful();
            self::assertNotEmpty($this->decode()['items']);
        } finally {
            $connection->executeStatement('DROP TABLE IF EXISTS widgets');
            $connection->executeStatement('DROP TABLE IF EXISTS widgets_uuid');
        }
    }

    public function testSqlConsoleRunsQueriesAndStatementsAndAudits(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $token = $this->login('admin@bank.local');
        $headers = $this->authHeaders($token);
        $connection = $this->em->getConnection();

        try {
            $this->json('POST', '/api/admin/database/sql', ['sql' => 'SELECT 1 AS one'], $token);
            self::assertResponseIsSuccessful();
            $result = $this->decode();
            self::assertSame('query', $result['kind']);
            self::assertSame(['one'], $result['columns']);
            self::assertSame(1, (int) $result['rows'][0]['one']);

            $this->json('POST', '/api/admin/database/sql', ['sql' => 'SELECT email FROM app_user'], $token);
            self::assertResponseIsSuccessful();
            self::assertContains('email', $this->decode()['columns']);

            // Write statement lifecycle through the console.
            $connection->executeStatement('CREATE TABLE sql_console_demo (id INTEGER PRIMARY KEY, name VARCHAR(80) NOT NULL)');
            $this->json('POST', '/api/admin/database/sql', [
                'sql' => "INSERT INTO sql_console_demo (id, name) VALUES (7, 'Console')",
            ], $token);
            self::assertResponseIsSuccessful();
            self::assertSame('statement', $this->decode()['kind']);
            self::assertSame(1, $this->decode()['affectedRows']);

            $this->json('POST', '/api/admin/database/sql', [
                'sql' => 'SELECT name FROM sql_console_demo WHERE id = 7',
            ], $token);
            self::assertSame('Console', $this->decode()['rows'][0]['name']);

            // Invalid SQL returns a 400 with the database error.
            $this->json('POST', '/api/admin/database/sql', ['sql' => 'SELECT FROM broken'], $token);
            self::assertResponseStatusCodeSame(400);
            self::assertIsString($this->decode()['error']);

            // Empty SQL is a validation error.
            $this->json('POST', '/api/admin/database/sql', ['sql' => '   '], $token);
            self::assertResponseStatusCodeSame(422);

            // Every execution is audited.
            $this->client->request(
                'GET',
                '/api/audit-logs?action=SQL_EXECUTE&limit=100',
                server: $headers,
            );
            self::assertResponseIsSuccessful();
            $entries = $this->decode()['items'];
            self::assertNotEmpty($entries);
            self::assertSame('SqlConsole', $entries[0]['entityType']);
            self::assertArrayHasKey('sql', $entries[0]['newValues']);
        } finally {
            $connection->executeStatement('DROP TABLE IF EXISTS sql_console_demo');
        }
    }

    public function testTableCsvExport(): void
    {
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        $token = $this->login('admin@bank.local');

        $this->client->request(
            'GET',
            '/api/admin/database/tables/app_user/export',
            server: $this->authHeaders($token),
        );
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertMatchesRegularExpression(
            '/attachment; filename="app_user-export-\d{4}-\d{2}-\d{2}-\d{6}\.csv"/',
            (string) $response->headers->get('Content-Disposition'),
        );
        $content = (string) $response->getContent();
        self::assertStringStartsWith("\xEF\xBB\xBF", $content);
        self::assertStringContainsString('email', $content);
        self::assertStringContainsString('admin@bank.local', $content);
    }

    private function createUser(
        string $email,
        string $role,
        string $firstName = 'Test',
        string $lastName = 'User',
    ): void {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        $user->setRole($role);
        $user->setIsActive(true);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPasswordHash($hasher->hashPassword($user, 'Password123!'));
        $this->em->persist($user);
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

        return '10.1.'.intdiv(self::$loginSequence, 250).'.'.((self::$loginSequence % 250) + 1);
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
}
