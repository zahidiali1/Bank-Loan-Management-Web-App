<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use App\Service\Import\CustomerImportService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ReportApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<string> */
    private array $filesToCleanup = [];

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

    protected function tearDown(): void
    {
        foreach ($this->filesToCleanup as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testReportsRequireAuthenticationAndRespectRolePermissions(): void
    {
        $this->client->request('GET', '/api/reports/overview');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/reports/export/customers?format=csv');
        self::assertResponseStatusCodeSame(403);

        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);

        $tokens = [
            'officer' => $this->login('officer@bank.local'),
            'analyst' => $this->login('analyst@bank.local'),
            'manager' => $this->login('manager@bank.local'),
            'admin' => $this->login('admin@bank.local'),
        ];

        foreach ($tokens as $role => $token) {
            $this->client->request('GET', '/api/reports/overview', server: $this->authHeaders($token));
            self::assertResponseIsSuccessful('Overview failed for '.$role);
            $overview = $this->decode();
            self::assertSame('MAD', $overview['currency']);
            self::assertArrayHasKey('kpis', $overview);
            self::assertSame(['total' => 0, 'active' => 0, 'archived' => 0], $overview['customers']);
            self::assertSame(
                ['total' => 0, 'active' => 0, 'closed' => 0, 'overdue' => 0, 'defaulted' => 0],
                $overview['loans'],
            );
            self::assertSame(['total' => 0], $overview['repayments']);

            $this->client->request('GET', '/api/reports/export/customers?format=csv', server: $this->authHeaders($token));
            self::assertResponseIsSuccessful('Customer CSV failed for '.$role);
            self::assertStringStartsWith('text/csv', (string) $this->client->getResponse()->headers->get('Content-Type'));
        }

        // Read-only analysts can view and export reports but cannot import customers.
        $this->client->request('GET', '/api/reports/import/customers/template', server: $this->authHeaders($tokens['analyst']));
        self::assertResponseStatusCodeSame(403);
        $this->uploadCsv('/api/reports/import/customers', $this->validImportCsv('AN-1', 'Nope'), 'customers.csv', $tokens['analyst']);
        self::assertResponseStatusCodeSame(403);

        // Officers, managers and admins can download the template and import customers.
        foreach (['officer', 'manager', 'admin'] as $index => $role) {
            $this->client->request('GET', '/api/reports/import/customers/template', server: $this->authHeaders($tokens[$role]));
            self::assertResponseIsSuccessful('Template failed for '.$role);
            $template = (string) $this->client->getResponse()->getContent();
            self::assertStringStartsWith("\xEF\xBB\xBF", $template);
            $firstLine = strtok(substr($template, 3), "\r\n");
            self::assertSame(
                implode(',', CustomerImportService::TEMPLATE_HEADERS),
                $firstLine,
            );

            $this->uploadCsv(
                '/api/reports/import/customers',
                $this->validImportCsv('IMP-'.$index, 'Imported '.$role, 'USER-'.$index),
                'customers.csv',
                $tokens[$role],
            );
            self::assertResponseStatusCodeSame(201);
            $payload = $this->decode();
            self::assertSame(1, $payload['imported']);
            self::assertSame('Imported 1 customer(s).', $payload['message']);

            $this->em->clear();
            $created = $this->em->getRepository(Customer::class)->findOneBy(['nationalId' => 'USER-'.$index]);
            self::assertInstanceOf(Customer::class, $created);
            self::assertSame($role.'@bank.local', $created->getCreatedBy()?->getEmail());
        }
    }

    public function testOverviewSummarizesLivePortfolio(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');

        $active = $this->createCustomer($officer, 'Sara', 'El Amrani', 'MA-OV-001');
        $archived = $this->createCustomer($officer, 'Youssef', 'Bennani', 'MA-OV-002');
        $archived->archive();
        $this->em->flush();

        $offer = $this->createOffer('Personal Flex');
        $application = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $active, $offer);
        $this->json('POST', '/api/loan-applications/'.$application['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loan = $this->decode()['loan'];

        $this->json('POST', '/api/loans/'.$loan['id'].'/repayments', [
            'amount' => '500.00',
            'method' => 'CASH',
            'note' => 'First payment',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/api/reports/overview', server: $this->authHeaders($analystToken));
        self::assertResponseIsSuccessful();
        $overview = $this->decode();

        self::assertSame('MAD', $overview['currency']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, (string) $overview['generatedAt']));
        self::assertSame(['total' => 2, 'active' => 1, 'archived' => 1], $overview['customers']);
        self::assertSame(
            ['total' => 1, 'active' => 1, 'closed' => 0, 'overdue' => 0, 'defaulted' => 0],
            $overview['loans'],
        );
        self::assertSame(['total' => 1], $overview['repayments']);

        $kpis = $overview['kpis'];
        self::assertSame(2, $kpis['totalCustomers']);
        self::assertSame(1, $kpis['activeCustomers']);
        self::assertSame(1, $kpis['activeLoans']);
        self::assertSame(0, $kpis['overdueLoans']);
        self::assertSame('0.00', $kpis['overdueAmount']);
        self::assertSame(1, bccomp($kpis['outstandingBalance'], '0', 2));
    }

    public function testExportsCustomerLoanAndRepaymentReportsWithFilters(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');

        $sara = $this->createCustomer($officer, 'Sara', 'El Amrani', 'MA-EX-001');
        $sara->setEmail('sara@example.com');
        $youssef = $this->createCustomer($officer, 'Youssef', 'Bennani', 'MA-EX-002');
        $youssef->archive();
        $this->em->flush();

        $offer = $this->createOffer('Home Plus');
        $application = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $sara, $offer);
        $this->json('POST', '/api/loan-applications/'.$application['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loan = $this->decode()['loan'];
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $this->json('POST', '/api/loans/'.$loan['id'].'/repayments', [
            'amount' => '500.00',
            'paymentDate' => $today,
            'method' => 'CARD',
            'note' => 'Card payment',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $repayment = $this->decode()['repayment'];
        $this->em->clear();

        // Customer CSV export with filters.
        $response = $this->download('/api/reports/export/customers?format=csv', $analystToken);
        self::assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertMatchesRegularExpression('/^attachment; filename="customers-report-\d{4}-\d{2}-\d{2}-\d{6}\.csv"$/', (string) $response->headers->get('Content-Disposition'));
        $rows = $this->parseCsv((string) $response->getContent());
        self::assertSame(array_slice($rows[0], 0, 4), ['externalRef', 'firstName', 'lastName', 'email']);
        self::assertCount(3, $rows);
        $exportedNames = array_map(static fn (array $row): string => $row[1].' '.$row[2], array_slice($rows, 1));
        sort($exportedNames);
        self::assertSame(['Sara El Amrani', 'Youssef Bennani'], $exportedNames);

        $archivedRows = $this->parseCsv((string) $this->download('/api/reports/export/customers?format=csv&status=ARCHIVED', $analystToken)->getContent());
        self::assertCount(2, $archivedRows);
        self::assertSame('Youssef', $archivedRows[1][1]);

        $activeRows = $this->parseCsv((string) $this->download('/api/reports/export/customers?format=csv&status=ACTIVE', $analystToken)->getContent());
        self::assertCount(2, $activeRows);
        self::assertSame('sara@example.com', $activeRows[1][3]);

        $this->client->request('GET', '/api/reports/export/customers?format=xlsx', server: $this->authHeaders($analystToken));
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/api/reports/export/customers?status=DELETED', server: $this->authHeaders($analystToken));
        self::assertResponseStatusCodeSame(422);

        // Customer PDF export.
        $pdf = $this->download('/api/reports/export/customers?format=pdf', $analystToken);
        self::assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        self::assertMatchesRegularExpression('/^attachment; filename="customers-report-\d{4}-\d{2}-\d{2}-\d{6}\.pdf"$/', (string) $pdf->headers->get('Content-Disposition'));
        $pdfBytes = (string) $pdf->getContent();
        self::assertStringStartsWith('%PDF-', $pdfBytes);
        self::assertGreaterThan(1000, strlen($pdfBytes));

        // Loan CSV export with status filter.
        $loanRows = $this->parseCsv((string) $this->download('/api/reports/export/loans?format=csv', $officerToken)->getContent());
        self::assertSame('reference', $loanRows[0][0]);
        self::assertCount(2, $loanRows);
        self::assertSame($loan['reference'], $loanRows[1][0]);
        self::assertSame('ACTIVE', $loanRows[1][1]);
        self::assertContains('Sara El Amrani', $loanRows[1]);
        self::assertContains((string) $loan['principalAmount'], $loanRows[1]);

        $closedLoans = $this->parseCsv((string) $this->download('/api/reports/export/loans?format=csv&status=CLOSED', $officerToken)->getContent());
        self::assertCount(1, $closedLoans);

        $this->client->request('GET', '/api/reports/export/loans?status=BOGUS', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);

        $loanPdf = (string) $this->download('/api/reports/export/loans?format=pdf&status=ACTIVE', $officerToken)->getContent();
        self::assertStringStartsWith('%PDF-', $loanPdf);

        // Repayment CSV export and date filters.
        $repaymentRows = $this->parseCsv((string) $this->download('/api/reports/export/repayments?format=csv', $officerToken)->getContent());
        self::assertSame('reference', $repaymentRows[0][0]);
        self::assertCount(2, $repaymentRows);
        self::assertSame($repayment['reference'], $repaymentRows[1][0]);
        self::assertContains('CARD', $repaymentRows[1]);
        self::assertContains('Card payment', $repaymentRows[1]);

        $sameDayRows = $this->parseCsv((string) $this->download(
            '/api/reports/export/repayments?format=csv&from='.$today.'&to='.$today,
            $officerToken,
        )->getContent());
        self::assertCount(2, $sameDayRows);

        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $outOfRangeRows = $this->parseCsv((string) $this->download(
            '/api/reports/export/repayments?format=csv&from='.$tomorrow,
            $officerToken,
        )->getContent());
        self::assertCount(1, $outOfRangeRows);

        $this->client->request('GET', '/api/reports/export/repayments?from=not-a-date', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/api/reports/export/repayments?from='.$tomorrow.'&to='.$today, server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);

        $repaymentPdf = (string) $this->download('/api/reports/export/repayments?format=pdf&from='.$today.'&to='.$today, $officerToken)->getContent();
        self::assertStringStartsWith('%PDF-', $repaymentPdf);
    }

    public function testCustomerImportValidatesRowsAtomicallyAndWritesAuditTrail(): void
    {
        [$officerToken] = $this->seedUsers();
        $managerToken = $this->login('manager@bank.local');
        $officer = $this->user('officer@bank.local');

        $existing = $this->createCustomer($officer, 'Existing', 'Customer', 'MA-IMP-EXIST');
        $existing->setExternalRef('EXT-EXIST');
        $this->em->flush();

        // Valid file: quoted commas, comma formatted amounts, mixed case enums, archived status and BOM.
        $csv = "\xEF\xBB\xBF"
            ."externalRef,firstName,lastName,email,phone,dateOfBirth,nationalId,addressLine1,addressLine2,city,country,employmentStatus,employerName,monthlyIncome,monthlyDebts,creditScore,notes,status\r\n"
            .'EXT-1,Nadia,Berrada,Nadia@Example.com,+212600000010,1990-05-14,MA-IMP-001,"12 Rue A, Apt 3",,Rabat,Morocco,employed,Acme,"15,000.00","2,000.00",700,Imported customer,ACTIVE'."\r\n"
            .',Omar,Alami,omar@example.com,,1985-11-02,MA-IMP-002,5 Avenue B,Suite 2,Casablanca,Morocco,self_employed,,0.00,,,,"ARCHIVED"'."\r\n";

        $this->uploadCsv('/api/reports/import/customers', $csv, 'customers.csv', $officerToken);
        self::assertResponseStatusCodeSame(201);
        $payload = $this->decode();
        self::assertSame(2, $payload['imported']);

        $this->em->clear();
        $nadia = $this->em->getRepository(Customer::class)->findOneBy(['nationalId' => 'MA-IMP-001']);
        self::assertInstanceOf(Customer::class, $nadia);
        self::assertSame('EXT-1', $nadia->getExternalRef());
        self::assertSame('Nadia', $nadia->getFirstName());
        self::assertSame('Berrada', $nadia->getLastName());
        self::assertSame('nadia@example.com', $nadia->getEmail());
        self::assertSame('+212600000010', $nadia->getPhone());
        self::assertSame('1990-05-14', $nadia->getDateOfBirth()?->format('Y-m-d'));
        self::assertSame('12 Rue A, Apt 3', $nadia->getAddressLine1());
        self::assertNull($nadia->getAddressLine2());
        self::assertSame('Rabat', $nadia->getCity());
        self::assertSame('Morocco', $nadia->getCountry());
        self::assertSame(Customer::EMPLOYED, $nadia->getEmploymentStatus());
        self::assertSame('Acme', $nadia->getEmployerName());
        self::assertSame('15000.00', bcadd($nadia->getMonthlyIncome(), '0', 2));
        self::assertSame('2000.00', bcadd($nadia->getMonthlyDebts(), '0', 2));
        self::assertSame(700, $nadia->getCreditScore());
        self::assertSame('Imported customer', $nadia->getNotes());
        self::assertSame(Customer::STATUS_ACTIVE, $nadia->getStatus());
        self::assertNull($nadia->getArchivedAt());
        self::assertSame('officer@bank.local', $nadia->getCreatedBy()?->getEmail());

        $omar = $this->em->getRepository(Customer::class)->findOneBy(['nationalId' => 'MA-IMP-002']);
        self::assertInstanceOf(Customer::class, $omar);
        self::assertSame(Customer::STATUS_ARCHIVED, $omar->getStatus());
        self::assertNotNull($omar->getArchivedAt());
        self::assertSame('0.00', bcadd($omar->getMonthlyIncome(), '0', 2));
        self::assertSame('0.00', bcadd($omar->getMonthlyDebts(), '0', 2));
        self::assertSame('Suite 2', $omar->getAddressLine2());
        self::assertSame('omar@example.com', $omar->getEmail());
        self::assertNull($omar->getPhone());

        // Each imported customer generates an automatic audit trail row with the importing actor.
        $this->client->request(
            'GET',
            '/api/audit-logs?entityType=Customer&action=CREATE&actorId='.(string) $officer->getId().'&limit=100',
            server: $this->authHeaders($managerToken),
        );
        self::assertResponseIsSuccessful();
        $audit = $this->decode();
        self::assertSame(2, $audit['pagination']['total']);
        $auditNationalIds = [];
        foreach ($audit['items'] as $item) {
            self::assertSame('officer@bank.local', $item['actor']['email'] ?? null);
            $auditNationalIds[] = $item['newValues']['nationalId'] ?? null;
        }
        sort($auditNationalIds);
        self::assertSame(['MA-IMP-001', 'MA-IMP-002'], $auditNationalIds);

        // Header errors.
        $this->uploadCsv('/api/reports/import/customers', "firstName,lastName\nSara,El Amrani\n", 'bad.csv', $officerToken);
        self::assertResponseStatusCodeSame(422);
        $headerErrors = $this->decode()['errors'];
        self::assertIsArray($headerErrors);
        self::assertContains('header', array_column($headerErrors, 'field'));
        self::assertContains('Missing required column: dateOfBirth.', array_column($headerErrors, 'message'));

        // Atomic validation: one bad row rejects the whole file and leaves existing data untouched.
        $badRows = "firstName,lastName,dateOfBirth,nationalId,addressLine1,city,country,employmentStatus,monthlyIncome,monthlyDebts,email,creditScore,status,externalRef\n"
            ."Valid,Row,1990-05-14,MA-IMP-NEW,1 Rue A,Rabat,Morocco,EMPLOYED,10000.00,0.00,valid@example.com,650,ACTIVE,\n"
            ."Duplicate,Row,1990-05-14,MA-IMP-NEW,1 Rue B,Rabat,Morocco,EMPLOYED,10000.00,0.00,dup@example.com,650,ACTIVE,\n"
            ."Bad,Row,1990-02-30,MA-IMP-BAD,1 Rue C,Rabat,Morocco,FREELANCE,-5.00,abc,not-an-email,900,PENDING,\n"
            .",Missing,1990-05-14,MA-IMP-EXIST,,,Morocco,EMPLOYED,10000.00,0.00,,,ACTIVE,EXT-EXIST\n"
            ."Extra,Cols,1990-05-14,MA-IMP-EXTRA,1 Rue D,Rabat,Morocco,EMPLOYED,10000.00,0.00,,,ACTIVE,,unexpected\n";
        $this->uploadCsv('/api/reports/import/customers', $badRows, 'bad-rows.csv', $officerToken);
        self::assertResponseStatusCodeSame(422);
        $rowErrors = $this->decode()['errors'];
        self::assertIsArray($rowErrors);
        $byRow = [];
        foreach ($rowErrors as $error) {
            $byRow[$error['row']][] = $error['field'];
        }
        self::assertContains('nationalId', $byRow[3]);
        self::assertContains('dateOfBirth', $byRow[4]);
        self::assertContains('employmentStatus', $byRow[4]);
        self::assertContains('monthlyIncome', $byRow[4]);
        self::assertContains('monthlyDebts', $byRow[4]);
        self::assertContains('email', $byRow[4]);
        self::assertContains('creditScore', $byRow[4]);
        self::assertContains('status', $byRow[4]);
        self::assertContains('firstName', $byRow[5]);
        self::assertContains('addressLine1', $byRow[5]);
        self::assertContains('city', $byRow[5]);
        self::assertContains('nationalId', $byRow[5]);
        self::assertContains('externalRef', $byRow[5]);
        self::assertContains('row', $byRow[6]);

        $this->em->clear();
        self::assertNull($this->em->getRepository(Customer::class)->findOneBy(['nationalId' => 'MA-IMP-NEW']));
        self::assertNull($this->em->getRepository(Customer::class)->findOneBy(['nationalId' => 'MA-IMP-EXTRA']));
        self::assertCount(3, $this->em->getRepository(Customer::class)->findAll());

        // File-level validation.
        $this->uploadCsv('/api/reports/import/customers', $this->validImportCsv('TXT-1', 'Text file', 'TXT-1'), 'customers.txt', $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('file', $this->decode()['errors']);

        $this->client->request('POST', '/api/reports/import/customers', [], [], $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('file', $this->decode()['errors']);

        $this->uploadCsv('/api/reports/import/customers', " \n", 'empty.csv', $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('file', $this->decode()['errors'][0]['field'] ?? null);

        $tooMany = "firstName,lastName,dateOfBirth,nationalId,addressLine1,city,country,employmentStatus,monthlyIncome\n";
        for ($i = 0; $i <= CustomerImportService::MAX_ROWS; ++$i) {
            $tooMany .= 'Row,Number,1990-05-14,MA-MANY-'.$i.',1 Rue A,Rabat,Morocco,EMPLOYED,10000.00'."\n";
        }
        $this->uploadCsv('/api/reports/import/customers', $tooMany, 'too-many.csv', $officerToken);
        self::assertResponseStatusCodeSame(422);
        $tooManyError = $this->decode()['errors'][0] ?? [];
        self::assertSame('file', $tooManyError['field'] ?? null);
        self::assertStringContainsString((string) CustomerImportService::MAX_ROWS, (string) ($tooManyError['message'] ?? ''));
    }

    public function testCsvExportNeutralisesFormulaInjectionFromStoredCustomers(): void
    {
        [$officerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer, '=HYPERLINK("http://evil")', 'Bennani', 'MA-FORMULA');
        $customer->setNotes('+SUM(A1:A2)');
        $this->em->flush();

        $rows = $this->parseCsv((string) $this->download('/api/reports/export/customers?format=csv', $officerToken)->getContent());
        self::assertStringStartsWith("'=", $rows[1][1]);
        self::assertSame("'+SUM(A1:A2)", $rows[1][17]);
    }

    private function validImportCsv(string $externalRef, string $firstName, string $nationalId = 'MA-VALID'): string
    {
        return "externalRef,firstName,lastName,dateOfBirth,nationalId,addressLine1,city,country,employmentStatus,monthlyIncome\n"
            .$externalRef.','.$firstName.',Tester,1991-03-04,'.$nationalId.',1 Rue Test,Casablanca,Morocco,EMPLOYED,9000.00'."\n";
    }

    private function uploadCsv(string $uri, string $content, string $filename, string $token): void
    {
        $path = tempnam(sys_get_temp_dir(), 'blm-csv');
        self::assertIsString($path);
        file_put_contents($path, $content);
        $this->filesToCleanup[] = $path;
        $file = new UploadedFile($path, $filename, 'text/csv', null, true);

        $this->client->request(
            'POST',
            $uri,
            [],
            ['file' => $file],
            [
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'HTTP_ACCEPT' => 'application/json',
                'REMOTE_ADDR' => '10.55.0.1',
            ],
        );
    }

    private function download(string $uri, string $token): \Symfony\Component\HttpFoundation\Response
    {
        $this->client->request('GET', $uri, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ACCEPT' => 'application/json',
        ]);
        self::assertResponseIsSuccessful($uri);

        return $this->client->getResponse();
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

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function seedUsers(): array
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);

        return [
            $this->login('officer@bank.local'),
            $this->login('analyst@bank.local'),
            $this->login('manager@bank.local'),
        ];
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

    private function createCustomer(AppUser $createdBy, string $firstName, string $lastName, string $nationalId): Customer
    {
        $customer = new Customer();
        $customer->setCreatedBy($createdBy);
        $customer->setFirstName($firstName);
        $customer->setLastName($lastName);
        $customer->setDateOfBirth(new \DateTimeImmutable('1992-05-14'));
        $customer->setNationalId($nationalId);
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

    /**
     * @return array<string, mixed>
     */
    private function createApprovedApplication(
        string $officerToken,
        string $analystToken,
        string $managerToken,
        Customer $customer,
        LoanOffer $offer,
    ): array {
        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '20000.00',
            'requestedTermMonths' => 24,
            'purpose' => 'Home renovation',
            'currency' => 'MAD',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $applicationId = (string) $this->decode()['loanApplication']['id'];

        $this->json('POST', '/api/loan-applications/'.$applicationId.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$applicationId.'/approve', ['comment' => 'Approved'], $managerToken);
        self::assertResponseIsSuccessful();

        /** @var array<string, mixed> $application */
        $application = $this->decode()['loanApplication'];

        return $application;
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
