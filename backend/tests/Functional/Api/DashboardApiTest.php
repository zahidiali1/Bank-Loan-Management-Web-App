<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\Installment;
use App\Entity\LoanOffer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DashboardApiTest extends WebTestCase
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

    public function testDashboardRequiresAuthenticationAndReturnsZeroesWhenEmpty(): void
    {
        $this->client->request('GET', '/api/dashboard');
        self::assertResponseStatusCodeSame(403);

        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $officerToken = $this->login('officer@bank.local');

        $this->client->request('GET', '/api/dashboard', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $data = $this->decode();

        self::assertSame('MAD', $data['currency']);
        self::assertNotEmpty($data['asOf']);

        $kpis = $data['kpis'];
        self::assertSame(0, $kpis['totalCustomers']);
        self::assertSame(0, $kpis['activeCustomers']);
        self::assertSame(0, $kpis['activeLoans']);
        self::assertSame(0, $kpis['overdueLoans']);
        self::assertSame('0.00', $kpis['outstandingBalance']);
        self::assertSame('0.00', $kpis['overdueAmount']);

        $charts = $data['charts'];
        self::assertSame((int) (new \DateTimeImmutable())->format('Y'), $charts['year']);
        self::assertSame(array_fill(0, 12, '0.00'), $charts['monthlyDisbursements']);
        self::assertSame(array_fill(0, 12, '0.00'), $charts['repayments']);
        self::assertSame(array_fill(0, 12, '0.00'), $charts['overdue']);
        self::assertSame([
            ['type' => 'PERSONAL', 'count' => 0],
            ['type' => 'HOME', 'count' => 0],
            ['type' => 'AUTO', 'count' => 0],
            ['type' => 'BUSINESS', 'count' => 0],
        ], $charts['loanMix']);
        self::assertSame([], $data['recentActivity']);

        // Every authenticated role can load the dashboard.
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);
        foreach (['analyst@bank.local', 'manager@bank.local', 'admin@bank.local'] as $email) {
            $token = $this->login($email);
            $this->client->request('GET', '/api/dashboard', server: $this->authHeaders($token));
            self::assertResponseIsSuccessful();
        }
    }

    public function testDashboardAggregatesLiveKpisChartsActivityAndCurrency(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');

        $sara = $this->createCustomer($officer, 'Sara', 'El Amrani');
        $archived = $this->createCustomer($officer, 'Archived', 'Customer');
        $archived->setStatus(Customer::STATUS_ARCHIVED);
        $this->em->flush();
        $youssef = $this->createCustomer($officer, 'Youssef', 'Bennani');

        $personal = $this->createOffer('Personal Flex', LoanOffer::TYPE_PERSONAL);
        $home = $this->createOffer('Home Plus', LoanOffer::TYPE_HOME);
        $this->createOffer('Auto Drive', LoanOffer::TYPE_AUTO);

        $today = (new \DateTimeImmutable('today'))->setTime(0, 0);
        $currentMonth = (int) $today->format('n') - 1;
        $rates = $this->fallbackRates();

        // Loan A: MAD personal loan, disbursed today.
        $appA = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $sara, $personal, [
            'requestedAmount' => '12000.00',
            'requestedTermMonths' => 12,
            'currency' => 'MAD',
        ]);
        $this->json('POST', '/api/loan-applications/'.$appA['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loanA = $this->decode()['loan'];

        // Loan B: EUR home loan, disbursed today (must be converted into MAD).
        $appB = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $youssef, $home, [
            'requestedAmount' => '10000.00',
            'requestedTermMonths' => 12,
            'currency' => 'EUR',
        ]);
        $this->json('POST', '/api/loan-applications/'.$appB['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loanB = $this->decode()['loan'];

        // Record a partial repayment on Loan A today.
        $this->json('POST', '/api/loans/'.$loanA['id'].'/repayments', [
            'amount' => '500.00',
            'paymentDate' => $today->format('Y-m-d'),
            'method' => 'CASH',
            'note' => 'Partial cash payment',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $repaymentPayload = $this->decode();
        $repayment = $repaymentPayload['repayment'];
        $loanAAfterRepayment = $repaymentPayload['loan'];

        $firstInstallment = $loanAAfterRepayment['installments'][0];
        self::assertSame('PARTIAL', $firstInstallment['status']);
        $overdueRemaining = $firstInstallment['remainingDue'];

        // Backdate Loan A's first installment so it becomes overdue today.
        $overdueDue = $today->modify('-5 days');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $installment = $em->find(Installment::class, $firstInstallment['id']);
        self::assertInstanceOf(Installment::class, $installment);
        $installment->setDueDate($overdueDue);
        $em->flush();

        $this->client->request('GET', '/api/dashboard', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $data = $this->decode();

        // ----- KPIs -----
        $loanAOutstanding = bcadd(
            bcadd($loanAAfterRepayment['outstandingPrincipal'], $loanAAfterRepayment['outstandingInterest'], 2),
            $loanAAfterRepayment['outstandingFees'],
            2,
        );
        $loanBOutstandingEur = bcadd(
            bcadd($loanB['outstandingPrincipal'], $loanB['outstandingInterest'], 2),
            $loanB['outstandingFees'],
            2,
        );
        $expectedOutstanding = bcadd($loanAOutstanding, $this->toMad($loanBOutstandingEur, 'EUR', $rates), 2);

        $kpis = $data['kpis'];
        self::assertSame(3, $kpis['totalCustomers']);
        self::assertSame(2, $kpis['activeCustomers']);
        self::assertSame(2, $kpis['activeLoans']);
        self::assertSame(1, $kpis['overdueLoans']);
        self::assertSame($expectedOutstanding, $kpis['outstandingBalance']);
        self::assertSame($overdueRemaining, $kpis['overdueAmount']);

        // ----- Charts -----
        $charts = $data['charts'];
        self::assertSame((int) $today->format('Y'), $charts['year']);

        $expectedDisbursements = array_fill(0, 12, '0.00');
        $expectedDisbursements[$currentMonth] = bcadd(
            $this->toMad('12000.00', 'MAD', $rates),
            $this->toMad('10000.00', 'EUR', $rates),
            2,
        );
        self::assertSame($expectedDisbursements, $charts['monthlyDisbursements']);
        self::assertSame('122088.06', $expectedDisbursements[$currentMonth]);

        $expectedRepayments = array_fill(0, 12, '0.00');
        $expectedRepayments[$currentMonth] = '500.00';
        self::assertSame($expectedRepayments, $charts['repayments']);

        $expectedOverdue = array_fill(0, 12, '0.00');
        if ($overdueDue->format('Y') === $today->format('Y')) {
            $expectedOverdue[(int) $overdueDue->format('n') - 1] = $overdueRemaining;
        }
        self::assertSame($expectedOverdue, $charts['overdue']);

        self::assertSame([
            ['type' => 'PERSONAL', 'count' => 1],
            ['type' => 'HOME', 'count' => 1],
            ['type' => 'AUTO', 'count' => 0],
            ['type' => 'BUSINESS', 'count' => 0],
        ], $charts['loanMix']);

        // ----- Recent activity -----
        $activity = $data['recentActivity'];
        self::assertCount(8, $activity);

        $types = array_column($activity, 'type');
        self::assertSame(2, count(array_keys($types, 'APPLICATION_SUBMITTED', true)));
        self::assertSame(2, count(array_keys($types, 'APPLICATION_APPROVED', true)));
        self::assertSame(2, count(array_keys($types, 'LOAN_DISBURSED', true)));
        self::assertSame(1, count(array_keys($types, 'REPAYMENT_RECORDED', true)));
        self::assertSame(1, count(array_keys($types, 'INSTALLMENT_OVERDUE', true)));

        $previous = null;
        foreach ($activity as $event) {
            $occurredAt = new \DateTimeImmutable((string) $event['occurredAt']);
            if ($previous instanceof \DateTimeImmutable) {
                self::assertLessThanOrEqual($previous->getTimestamp(), $occurredAt->getTimestamp());
            }
            $previous = $occurredAt;
        }

        $byType = [];
        foreach ($activity as $event) {
            $byType[$event['type']] = $event;
        }

        $repaymentEvent = $byType['REPAYMENT_RECORDED'];
        self::assertSame('repayment-recorded-'.$repayment['id'], $repaymentEvent['id']);
        self::assertSame($repayment['reference'], $repaymentEvent['reference']);
        self::assertSame('500.00', $repaymentEvent['amount']);
        self::assertSame('MAD', $repaymentEvent['currency']);
        self::assertSame('Sara El Amrani', $repaymentEvent['customerName']);
        self::assertSame('Loan', $repaymentEvent['relatedEntityType']);
        self::assertSame($loanA['id'], $repaymentEvent['relatedEntityId']);
        self::assertSame($loanA['reference'], $repaymentEvent['loanReference']);

        $overdueEvent = $byType['INSTALLMENT_OVERDUE'];
        self::assertSame($overdueRemaining, $overdueEvent['amount']);
        self::assertSame(1, $overdueEvent['installmentNumber']);
        self::assertSame($overdueDue->format('Y-m-d'), $overdueEvent['dueDate']);
        self::assertSame($loanA['id'], $overdueEvent['relatedEntityId']);

        $disbursedEvent = $byType['LOAN_DISBURSED'];
        self::assertContains($disbursedEvent['relatedEntityId'], [$loanA['id'], $loanB['id']]);
        self::assertContains($disbursedEvent['currency'], ['MAD', 'EUR']);
        self::assertSame('Loan', $disbursedEvent['relatedEntityType']);
    }

    public function testRecentActivityIncludesRejectionsAndCapsAtEightEvents(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer, 'Sara', 'El Amrani');
        $offer = $this->createOffer('Personal Flex', LoanOffer::TYPE_PERSONAL);

        // Four rejected applications produce eight events (submitted + rejected) ...
        for ($i = 0; $i < 4; ++$i) {
            $id = $this->createApplication($officerToken, $customer, $offer, [
                'requestedAmount' => '8000.00',
                'requestedTermMonths' => 12,
            ]);
            $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
            self::assertResponseIsSuccessful();
            $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
            self::assertResponseIsSuccessful();
            $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => 'Too risky'], $managerToken);
            self::assertResponseIsSuccessful();
        }

        // ... and one submitted-only application adds a ninth event beyond the cap.
        $submittedId = $this->createApplication($officerToken, $customer, $offer, [
            'requestedAmount' => '8000.00',
            'requestedTermMonths' => 12,
        ]);
        $this->json('POST', '/api/loan-applications/'.$submittedId.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/dashboard', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $activity = $this->decode()['recentActivity'];

        self::assertCount(8, $activity);
        $types = array_column($activity, 'type');
        self::assertContains('APPLICATION_REJECTED', $types);
        self::assertContains('APPLICATION_SUBMITTED', $types);
        self::assertNotContains('LOAN_DISBURSED', $types);

        $byType = [];
        foreach ($activity as $event) {
            $byType[$event['type']] = $event;
        }
        self::assertSame('LoanApplication', $byType['APPLICATION_REJECTED']['relatedEntityType']);
        self::assertNotSame($submittedId, $byType['APPLICATION_REJECTED']['relatedEntityId']);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function createApprovedApplication(
        string $officerToken,
        string $analystToken,
        string $managerToken,
        Customer $customer,
        LoanOffer $offer,
        array $overrides = [],
    ): array {
        $id = $this->createApplication($officerToken, $customer, $offer, $overrides);
        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$id.'/approve', ['comment' => 'Approved'], $managerToken);
        self::assertResponseIsSuccessful();

        /** @var array<string, mixed> $application */
        $application = $this->decode()['loanApplication'];

        return $application;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createApplication(
        string $token,
        Customer $customer,
        LoanOffer $offer,
        array $overrides = [],
    ): string {
        $this->json('POST', '/api/loan-applications', array_merge([
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '20000.00',
            'requestedTermMonths' => 24,
            'purpose' => 'Home renovation',
            'currency' => 'MAD',
        ], $overrides), $token);
        self::assertResponseStatusCodeSame(201);

        /** @var array<string, mixed> $application */
        $application = $this->decode()['loanApplication'];

        return (string) $application['id'];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function seedUsers(): array
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('admin@bank.local', AppUser::ROLE_ADMIN);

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

    private function createCustomer(AppUser $createdBy, string $firstName, string $lastName): Customer
    {
        $customer = new Customer();
        $customer->setCreatedBy($createdBy);
        $customer->setFirstName($firstName);
        $customer->setLastName($lastName);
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

    private function createOffer(string $name, string $type): LoanOffer
    {
        $offer = new LoanOffer();
        $offer->setName($name);
        $offer->setSlug(strtolower(str_replace(' ', '-', $name)).'-'.bin2hex(random_bytes(3)));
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
        $offer->setIsActive(true);
        $this->em->persist($offer);
        $this->em->flush();

        return $offer;
    }

    /**
     * @return array<string, float>
     */
    private function fallbackRates(): array
    {
        $path = static::getContainer()->getParameter('kernel.project_dir').'/config/exchange_rates_fallback.json';
        /** @var array<string, float> $rates */
        $rates = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $rates;
    }

    /**
     * Mirrors the dashboard reporting-currency conversion against the bundled rates.
     *
     * @param array<string, float> $rates
     */
    private function toMad(string $amount, string $currency, array $rates): string
    {
        $normalized = bcadd($amount, '0', 2);
        if ($currency === 'MAD') {
            return $normalized;
        }
        $factor = bcdiv(
            number_format($rates['MAD'], 8, '.', ''),
            number_format($rates[$currency], 8, '.', ''),
            12,
        );
        $converted = bcmul($normalized, $factor, 6);

        return bcadd(bcadd($converted, '0.005', 3), '0', 2);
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
