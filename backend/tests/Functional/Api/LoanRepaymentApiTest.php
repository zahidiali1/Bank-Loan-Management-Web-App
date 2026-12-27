<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class LoanRepaymentApiTest extends WebTestCase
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

    public function testDisbursementLifecycleSchedulePermissionsAndCollateralLink(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $draftId = $this->createApplication($officerToken, $customer, $offer, [
            'requestedAmount' => '8000.00',
            'requestedTermMonths' => 12,
        ]);

        $application = $this->createApprovedApplication(
            $officerToken,
            $analystToken,
            $managerToken,
            $customer,
            $offer,
            [
                'requestedAmount' => '12000.00',
                'requestedTermMonths' => 12,
                'currency' => 'EUR',
            ],
            [
                'type' => 'PROPERTY',
                'description' => 'Casablanca apartment',
                'estimatedValue' => '150000.00',
                'currency' => 'EUR',
            ],
        );
        $id = $application['id'];
        self::assertSame('APPROVED', $application['status']);
        self::assertSame('EUR', $application['currency']);
        self::assertCount(1, $application['collaterals']);
        $collateralId = $application['collaterals'][0]['id'];
        self::assertNull($application['loan']);

        $this->client->request('GET', '/api/loan-applications/'.$id, server: $this->authHeaders($managerToken));
        self::assertResponseIsSuccessful();
        $managerView = $this->decode()['loanApplication'];
        self::assertTrue($managerView['permissions']['canDisburse']);

        $this->client->request('GET', '/api/loan-applications/'.$id, server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        self::assertFalse($this->decode()['loanApplication']['permissions']['canDisburse']);

        $this->json('POST', '/api/loan-applications/'.$id.'/disburse', [], $officerToken);
        self::assertResponseStatusCodeSame(403);
        $this->json('POST', '/api/loan-applications/'.$id.'/disburse', [], $analystToken);
        self::assertResponseStatusCodeSame(403);
        $this->json('POST', '/api/loan-applications/'.$draftId.'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(409);

        $this->json('POST', '/api/loan-applications/'.$id.'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $disbursed = $this->decode();
        $loan = $disbursed['loan'];
        $appAfter = $disbursed['loanApplication'];

        self::assertSame('DISBURSED', $appAfter['status']);
        self::assertFalse($appAfter['permissions']['canDisburse']);
        self::assertSame($loan['id'], $appAfter['loan']['id']);
        self::assertMatchesRegularExpression('/^LN-\d{4}-00001$/', $loan['reference']);
        self::assertSame('ACTIVE', $loan['status']);
        self::assertSame('EUR', $loan['currency']);
        self::assertSame('12000.00', $loan['principalAmount']);
        self::assertSame('7.50', $loan['annualInterestRate']);
        self::assertSame(12, $loan['termMonths']);
        self::assertSame('ANNUITY', $loan['paymentMethod']);
        self::assertSame($application['calculation']['monthlyPayment'], $loan['monthlyPayment']);
        self::assertSame($application['calculation']['totalInterest'], $loan['totalInterest']);
        self::assertSame($application['calculation']['totalCost'], $loan['totalCost']);
        self::assertSame('12000.00', $loan['outstandingPrincipal']);
        self::assertSame('0.00', $loan['outstandingFees']);
        self::assertSame('manager@bank.local', $loan['disbursedBy']['email']);
        self::assertSame($customer->getId()->toRfc4122(), $loan['customer']['id']);
        self::assertSame('Personal Flex', $loan['loanOffer']['name']);
        self::assertSame($id, $loan['application']['id']);
        self::assertNull($loan['closedAt']);
        self::assertSame([], $loan['repayments']);

        // Schedule integrity.
        $installments = $loan['installments'];
        self::assertCount(12, $installments);
        $firstDue = (new \DateTimeImmutable('today'))->modify('+1 month')->format('Y-m-d');
        self::assertSame(1, $installments[0]['sequenceNumber']);
        self::assertSame($firstDue, $installments[0]['dueDate']);
        self::assertSame($firstDue, $loan['nextDueDate']);
        self::assertSame('PENDING', $installments[0]['status']);
        self::assertSame(0, $installments[0]['daysOverdue']);
        self::assertSame('0.00', $installments[0]['feeDue']);
        self::assertSame('0.00', $installments[0]['principalPaid']);
        self::assertSame('75.00', $installments[0]['interestDue']);
        self::assertSame('0.00', $installments[11]['remainingBalance']);

        $sumPrincipal = '0.00';
        $sumInterest = '0.00';
        $sumTotal = '0.00';
        foreach ($installments as $index => $installment) {
            self::assertSame($index + 1, $installment['sequenceNumber']);
            $sumPrincipal = bcadd($sumPrincipal, $installment['principalDue'], 2);
            $sumInterest = bcadd($sumInterest, $installment['interestDue'], 2);
            $sumTotal = bcadd($sumTotal, $installment['totalDue'], 2);
            self::assertSame(
                bcadd($installment['principalDue'], $installment['interestDue'], 2),
                $installment['totalDue'],
            );
            self::assertSame($installment['totalDue'], $installment['remainingDue']);
        }
        self::assertSame('12000.00', $sumPrincipal);
        self::assertSame($sumInterest, $loan['outstandingInterest']);
        self::assertSame(bcadd($sumPrincipal, $sumInterest, 2), $sumTotal);

        // Collateral is linked to the newly created loan.
        self::assertCount(1, $loan['collaterals']);
        self::assertSame($collateralId, $loan['collaterals'][0]['id']);
        self::assertSame('150000.00', $loan['collaterals'][0]['estimatedValue']);
        self::assertSame('EUR', $loan['collaterals'][0]['currency']);

        // Second disbursement is blocked.
        $this->json('POST', '/api/loan-applications/'.$id.'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(409);

        // Loan detail, listing, filters and permissions.
        $this->client->request('GET', '/api/loans/'.$loan['id'], server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $detail = $this->decode()['loan'];
        self::assertTrue($detail['permissions']['canRecordRepayment']);
        self::assertCount(12, $detail['installments']);
        self::assertSame($loan['reference'], $detail['reference']);

        $this->client->request('GET', '/api/loans/'.$loan['id'], server: $this->authHeaders($analystToken));
        self::assertResponseIsSuccessful();
        self::assertFalse($this->decode()['loan']['permissions']['canRecordRepayment']);

        $this->client->request('GET', '/api/loans', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $list = $this->decode();
        self::assertSame(1, $list['pagination']['total']);
        self::assertSame($loan['id'], $list['items'][0]['id']);
        self::assertArrayNotHasKey('installments', $list['items'][0]);

        $this->client->request('GET', '/api/loans?status=CLOSED', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->decode()['pagination']['total']);

        $this->client->request(
            'GET',
            '/api/loans?q='.rawurlencode($loan['reference']),
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);

        $this->client->request(
            'GET',
            '/api/loans?customerId='.$customer->getId(),
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);

        $this->client->request('GET', '/api/loans?status=NOPE', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('status', $this->decode()['errors']);

        $this->client->request('GET', '/api/loans?customerId=nope', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('customerId', $this->decode()['errors']);

        $this->client->request('GET', '/api/loans/not-a-uuid', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/loans', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testRepaymentAllocationValidationOverpaymentAndLoanClosing(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $application = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $customer, $offer, [
            'requestedAmount' => '12000.00',
            'requestedTermMonths' => 12,
        ]);
        $this->json('POST', '/api/loan-applications/'.$application['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loan = $this->decode()['loan'];
        $loanId = $loan['id'];

        // Validation errors do not touch the loan.
        $badPayloads = [
            [['amount' => '0', 'method' => 'CASH'], 'amount'],
            [['amount' => '-5', 'method' => 'CASH'], 'amount'],
            [['amount' => 'abc', 'method' => 'CASH'], 'amount'],
            [['method' => 'CASH'], 'amount'],
            [['amount' => '100.00', 'method' => 'BITCOIN'], 'method'],
            [['amount' => '100.00', 'method' => 'CASH', 'paymentDate' => '2026-13-40'], 'paymentDate'],
            [['amount' => '100.00', 'method' => 'CASH', 'paymentDate' => '27/12/2026'], 'paymentDate'],
            [['amount' => '100.00', 'method' => 'CASH', 'note' => str_repeat('x', 256)], 'note'],
        ];
        foreach ($badPayloads as [$payload, $field]) {
            $this->json('POST', '/api/loans/'.$loanId.'/repayments', $payload, $officerToken);
            self::assertResponseStatusCodeSame(422);
            self::assertArrayHasKey($field, $this->decode()['errors']);
        }

        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '100.00',
            'method' => 'CASH',
        ], $analystToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loans/not-a-uuid/repayments', [
            'amount' => '100.00',
            'method' => 'CASH',
        ], $officerToken);
        self::assertResponseStatusCodeSame(404);

        // Partial payment: 100.00 = 75.00 interest + 25.00 principal on installment 1.
        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '100.00',
            'method' => 'CASH',
            'paymentDate' => '2026-12-20',
            'note' => '  Partial cash payment  ',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $first = $this->decode();
        $repayment = $first['repayment'];
        self::assertMatchesRegularExpression('/^RP-\d{4}-00001$/', $repayment['reference']);
        self::assertSame('100.00', $repayment['amount']);
        self::assertSame('75.00', $repayment['interestAllocated']);
        self::assertSame('25.00', $repayment['principalAllocated']);
        self::assertSame('0.00', $repayment['feeAllocated']);
        self::assertSame('0.00', $repayment['unallocatedAmount']);
        self::assertSame('2026-12-20', $repayment['paymentDate']);
        self::assertSame('CASH', $repayment['method']);
        self::assertSame('Partial cash payment', $repayment['note']);
        self::assertSame('officer@bank.local', $repayment['recordedBy']['email']);
        self::assertCount(1, $repayment['allocations']);
        self::assertSame(1, $repayment['allocations'][0]['sequenceNumber']);
        self::assertSame('75.00', $repayment['allocations'][0]['interestAmount']);
        self::assertSame('25.00', $repayment['allocations'][0]['principalAmount']);
        self::assertSame('0.00', $repayment['allocations'][0]['feeAmount']);
        self::assertSame('11975.00', $first['loan']['outstandingPrincipal']);
        self::assertSame('PARTIAL', $first['loan']['installments'][0]['status']);
        self::assertSame('25.00', $first['loan']['installments'][0]['principalPaid']);
        self::assertSame('75.00', $first['loan']['installments'][0]['interestPaid']);
        self::assertSame(
            bcsub($loan['installments'][0]['totalDue'], '100.00', 2),
            $first['loan']['installments'][0]['remainingDue'],
        );
        self::assertSame('ACTIVE', $first['loan']['status']);
        self::assertTrue($first['loan']['permissions']['canRecordRepayment']);

        // Defaults: payment date defaults to today and method is required.
        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '10.00',
            'method' => 'CARD',
        ], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $second = $this->decode();
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $second['repayment']['paymentDate']);
        self::assertSame('10.00', $second['repayment']['principalAllocated']);

        $outstanding = bcadd(
            bcadd($second['loan']['outstandingPrincipal'], $second['loan']['outstandingInterest'], 2),
            $second['loan']['outstandingFees'],
            2,
        );
        $overpay = bcadd($outstanding, '500.00', 2);

        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => $overpay,
            'method' => 'BANK_TRANSFER',
            'paymentDate' => '2026-12-21',
            'note' => 'Settlement with overpayment',
        ], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $settled = $this->decode();
        $closing = $settled['repayment'];
        self::assertSame('500.00', $closing['unallocatedAmount']);
        self::assertSame($outstanding, bcadd(bcadd($closing['principalAllocated'], $closing['interestAllocated'], 2), $closing['feeAllocated'], 2));
        self::assertCount(12, $closing['allocations']);
        self::assertSame(1, $closing['allocations'][0]['sequenceNumber']);
        self::assertSame(12, $closing['allocations'][11]['sequenceNumber']);
        self::assertSame('0.00', $settled['loan']['outstandingPrincipal']);
        self::assertSame('0.00', $settled['loan']['outstandingInterest']);
        self::assertSame('0.00', $settled['loan']['outstandingFees']);
        self::assertSame('CLOSED', $settled['loan']['status']);
        self::assertNull($settled['loan']['nextDueDate']);
        self::assertNotNull($settled['loan']['closedAt']);
        self::assertFalse($settled['loan']['permissions']['canRecordRepayment']);
        foreach ($settled['loan']['installments'] as $installment) {
            self::assertSame('PAID', $installment['status']);
            self::assertSame('0.00', $installment['remainingDue']);
            self::assertNotNull($installment['paidAt']);
            self::assertSame(0, $installment['daysOverdue']);
        }

        $this->json('POST', '/api/loans/'.$loanId.'/repayments', [
            'amount' => '10.00',
            'method' => 'CASH',
        ], $managerToken);
        self::assertResponseStatusCodeSame(409);

        // Global repayment listing, filters and detail.
        $this->client->request('GET', '/api/repayments', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $list = $this->decode();
        self::assertSame(3, $list['pagination']['total']);
        self::assertSame('CARD', $list['items'][0]['method']);
        self::assertSame($loan['id'], $list['items'][0]['loan']['id']);

        $this->client->request('GET', '/api/repayments?method=CARD', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $byMethod = $this->decode();
        self::assertSame(1, $byMethod['pagination']['total']);
        self::assertSame($second['repayment']['id'], $byMethod['items'][0]['id']);

        $this->client->request(
            'GET',
            '/api/repayments?q='.rawurlencode($repayment['reference']),
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);

        $this->client->request(
            'GET',
            '/api/repayments?loanId='.$loanId,
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(3, $this->decode()['pagination']['total']);

        $this->client->request('GET', '/api/repayments?method=NOPE', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/api/repayments?loanId=nope', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/api/repayments/'.$repayment['id'], server: $this->authHeaders($analystToken));
        self::assertResponseIsSuccessful();
        $detail = $this->decode()['repayment'];
        self::assertCount(1, $detail['allocations']);
        self::assertSame($loan['reference'], $detail['loan']['reference']);

        $this->client->request('GET', '/api/repayments/not-a-uuid', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/loans/'.$loanId.'/repayments', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->decode()['items']);
        $this->client->request('GET', '/api/repayments', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testOverdueCommandMarksAndRestoresStanding(): void
    {
        [$officerToken, $analystToken, $managerToken] = $this->seedUsers();
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $application = $this->createApprovedApplication($officerToken, $analystToken, $managerToken, $customer, $offer, [
            'requestedAmount' => '6000.00',
            'requestedTermMonths' => 6,
        ]);
        $this->json('POST', '/api/loan-applications/'.$application['id'].'/disburse', [], $managerToken);
        self::assertResponseStatusCodeSame(201);
        $loan = $this->decode()['loan'];
        $firstDue = $loan['installments'][0]['dueDate'];
        $overdueDate = (new \DateTimeImmutable($firstDue))->modify('+10 days')->format('Y-m-d');

        $console = new Application(static::$kernel);
        $command = $console->find('app:check-overdue');

        $tester = new CommandTester($command);
        $exit = $tester->execute(['--as-of' => 'not-a-date']);
        self::assertSame(Command::INVALID, $exit);

        $tester->execute(['--as-of' => $overdueDate]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('1 loan(s), 1 installment(s) overdue', $tester->getDisplay());

        $this->client->request('GET', '/api/loans/'.$loan['id'], server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $overdue = $this->decode()['loan'];
        self::assertSame('OVERDUE', $overdue['status']);
        self::assertSame('OVERDUE', $overdue['installments'][0]['status']);
        self::assertSame(10, $overdue['installments'][0]['daysOverdue']);
        self::assertSame('PENDING', $overdue['installments'][1]['status']);
        self::assertSame(0, $overdue['installments'][1]['daysOverdue']);
        self::assertSame($firstDue, $overdue['nextDueDate']);

        // Running as of "today" restores the not-yet-due schedule.
        $tester->execute(['--as-of' => (new \DateTimeImmutable('today'))->format('Y-m-d')]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->client->request('GET', '/api/loans/'.$loan['id'], server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        $current = $this->decode()['loan'];
        self::assertSame('ACTIVE', $current['status']);
        self::assertSame('PENDING', $current['installments'][0]['status']);
        self::assertSame(0, $current['installments'][0]['daysOverdue']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @param array<string, mixed>|null $collateral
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
        ?array $collateral = null,
    ): array {
        $id = $this->createApplication($officerToken, $customer, $offer, $overrides);
        if ($collateral !== null) {
            $this->json('POST', '/api/loan-applications/'.$id.'/collaterals', $collateral, $officerToken);
            self::assertResponseStatusCodeSame(201);
        }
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

    /** @param array<string, mixed> $payload */
    private function json(string $method, string $uri, array $payload, ?string $token = null, string $ip = '127.0.0.1'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $ip];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string> */
    private function authHeaders(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'];
    }

    /** @return array<string, mixed> */
    private function decode(): array
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }
}
