<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class LoanApplicationApiTest extends WebTestCase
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
    }

    public function testFullApprovalWorkflow(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        $managerToken = $this->login('manager@bank.local');

        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '20000.00',
            'requestedTermMonths' => 24,
            'purpose' => 'Home renovation',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $created = $this->decode()['loanApplication'];
        $id = $created['id'];
        self::assertSame('DRAFT', $created['status']);
        self::assertMatchesRegularExpression('/^LA-\d{4}-00001$/', $created['reference']);
        self::assertSame('12000.00', $created['monthlyIncomeSnapshot']);
        self::assertSame('1500.00', $created['monthlyDebtsSnapshot']);
        self::assertSame(720, $created['creditScoreSnapshot']);
        self::assertSame('officer@bank.local', $created['submittedBy']['email']);
        self::assertSame('Sara', $created['customer']['firstName']);
        self::assertSame('Personal Flex', $created['loanOffer']['name']);
        self::assertSame('MAD', $created['loanOffer']['currency']);
        self::assertNotNull($created['calculation']['monthlyPayment']);
        self::assertTrue($created['eligibility']['eligible']);
        self::assertTrue($created['permissions']['canEdit']);
        self::assertTrue($created['permissions']['canSubmit']);
        self::assertTrue($created['permissions']['canDelete']);
        self::assertFalse($created['permissions']['canReview']);
        self::assertFalse($created['permissions']['canApprove']);
        self::assertTrue($created['permissions']['canComment']);
        self::assertTrue($created['permissions']['canManageCollateral']);

        $this->json('PUT', '/api/loan-applications/'.$id, [
            'requestedAmount' => '25000.00',
            'requestedTermMonths' => 36,
            'purpose' => 'Buy a family car',
        ], $officerToken);
        self::assertResponseIsSuccessful();
        $updated = $this->decode()['loanApplication'];
        self::assertSame('25000.00', $updated['requestedAmount']);
        self::assertSame(36, $updated['requestedTermMonths']);
        self::assertSame('Buy a family car', $updated['purpose']);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $submitted = $this->decode()['loanApplication'];
        self::assertSame('SUBMITTED', $submitted['status']);
        self::assertNotNull($submitted['submittedAt']);
        self::assertFalse($submitted['permissions']['canEdit']);
        self::assertFalse($submitted['permissions']['canSubmit']);

        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $officerToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();
        $reviewed = $this->decode()['loanApplication'];
        self::assertSame('UNDER_REVIEW', $reviewed['status']);
        self::assertSame('analyst@bank.local', $reviewed['reviewedBy']['email']);
        self::assertNotNull($reviewed['reviewedAt']);
        self::assertTrue($reviewed['permissions']['canRecommend']);
        self::assertFalse($reviewed['permissions']['canApprove']);

        $this->json('POST', '/api/loan-applications/'.$id.'/recommendation', [
            'recommendation' => 'APPROVE',
            'score' => 82,
            'note' => 'Strong repayment capacity',
        ], $analystToken);
        self::assertResponseIsSuccessful();
        $recommended = $this->decode()['loanApplication'];
        self::assertSame('APPROVE', $recommended['analystRecommendation']);
        self::assertSame(82, $recommended['analystScore']);
        self::assertSame('UNDER_REVIEW', $recommended['status']);
        self::assertCount(1, $recommended['comments']);
        self::assertSame('RECOMMENDATION', $recommended['comments'][0]['type']);
        self::assertSame('Strong repayment capacity', $recommended['comments'][0]['body']);
        self::assertSame('analyst@bank.local', $recommended['comments'][0]['author']['email']);

        $this->json('POST', '/api/loan-applications/'.$id.'/approve', ['comment' => 'Nope'], $analystToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/approve', [
            'comment' => 'Approved by credit committee',
        ], $managerToken);
        self::assertResponseIsSuccessful();
        $approved = $this->decode()['loanApplication'];
        self::assertSame('APPROVED', $approved['status']);
        self::assertSame('Approved by credit committee', $approved['decisionComment']);
        self::assertSame('manager@bank.local', $approved['decidedBy']['email']);
        self::assertNotNull($approved['decidedAt']);
        self::assertCount(2, $approved['comments']);
        self::assertSame('DECISION', $approved['comments'][1]['type']);
        self::assertSame('manager@bank.local', $approved['comments'][1]['author']['email']);
        self::assertFalse($approved['permissions']['canEdit']);
        self::assertFalse($approved['permissions']['canApprove']);
        self::assertFalse($approved['permissions']['canReject']);
        self::assertFalse($approved['permissions']['canManageCollateral']);
        self::assertTrue($approved['permissions']['canComment']);

        // Terminal state: no further transitions.
        $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => 'Too late'], $managerToken);
        self::assertResponseStatusCodeSame(409);
        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseStatusCodeSame(409);
        $this->client->request('DELETE', '/api/loan-applications/'.$id, server: $this->authHeaders($managerToken));
        self::assertResponseStatusCodeSame(409);
    }

    public function testApplicationCurrencyDefaultsValidatesAndPersists(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local');
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $default = $this->createApplication($token, $customer, $offer);
        self::assertSame('MAD', $default['currency']);

        $manual = $this->createApplication($token, $customer, $offer, ['currency' => 'eur']);
        self::assertSame('EUR', $manual['currency']);

        $this->json('POST', '/api/loan-applications', [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '20000.00',
            'requestedTermMonths' => 24,
            'purpose' => 'Home renovation',
            'currency' => 'EURO',
        ], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('currency', $this->decode()['errors']);

        $id = $manual['id'];
        $this->json('PUT', '/api/loan-applications/'.$id, ['currency' => 'gbp'], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('GBP', $this->decode()['loanApplication']['currency']);

        $this->json('PUT', '/api/loan-applications/'.$id, ['currency' => '12'], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('currency', $this->decode()['errors']);

        $this->client->request('GET', '/api/loan-applications/'.$id, server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        self::assertSame('GBP', $this->decode()['loanApplication']['currency']);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('GBP', $this->decode()['loanApplication']['currency']);

        $this->json('PUT', '/api/loan-applications/'.$id, ['currency' => 'USD'], $token);
        self::assertResponseStatusCodeSame(409);
    }

    public function testRejectionRequiresReasonAndIsTerminal(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        $managerToken = $this->login('manager@bank.local');

        $customer = $this->createCustomer($this->user('officer@bank.local'));
        $offer = $this->createOffer('Personal Flex');
        $application = $this->createApplication($officerToken, $customer, $offer);
        $id = $application['id'];

        $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => 'Too risky'], $officerToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => 'Incomplete file'], $managerToken);
        self::assertResponseStatusCodeSame(409);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();

        $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => 'Too risky'], $analystToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/reject', ['reason' => '   '], $managerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('reason', $this->decode()['errors']);

        $this->json('POST', '/api/loan-applications/'.$id.'/reject', [
            'reason' => 'Debt-to-income ratio too high',
        ], $managerToken);
        self::assertResponseIsSuccessful();
        $rejected = $this->decode()['loanApplication'];
        self::assertSame('REJECTED', $rejected['status']);
        self::assertSame('Debt-to-income ratio too high', $rejected['decisionComment']);
        self::assertSame('manager@bank.local', $rejected['decidedBy']['email']);
        self::assertCount(1, $rejected['comments']);
        self::assertSame('DECISION', $rejected['comments'][0]['type']);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseStatusCodeSame(409);
        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
        self::assertResponseStatusCodeSame(409);
        $this->json('POST', '/api/loan-applications/'.$id.'/approve', [], $managerToken);
        self::assertResponseStatusCodeSame(409);
    }

    public function testValidationAndRoleRestrictions(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');

        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');
        $otherCustomer = $this->createCustomer($officer, 'Omar', 'MA'.bin2hex(random_bytes(4)));

        $valid = [
            'customerId' => (string) $customer->getId(),
            'loanOfferId' => (string) $offer->getId(),
            'requestedAmount' => '20000.00',
            'requestedTermMonths' => 24,
            'purpose' => 'Home renovation',
        ];

        $this->json('POST', '/api/loan-applications', $valid, $analystToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications', [], $officerToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        foreach (['customerId', 'loanOfferId', 'requestedAmount', 'requestedTermMonths', 'purpose'] as $field) {
            self::assertArrayHasKey($field, $errors, sprintf('Missing validation error for %s.', $field));
        }

        $this->json('POST', '/api/loan-applications', array_merge($valid, [
            'requestedAmount' => '1000.00',
            'requestedTermMonths' => 120,
        ]), $officerToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('requestedAmount', $errors);
        self::assertArrayHasKey('requestedTermMonths', $errors);

        $this->json('POST', '/api/loan-applications', array_merge($valid, [
            'requestedAmount' => '-5.00',
            'requestedTermMonths' => 'abc',
        ]), $officerToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('requestedAmount', $errors);
        self::assertArrayHasKey('requestedTermMonths', $errors);

        $this->json('POST', '/api/loan-applications', array_merge($valid, [
            'customerId' => '00000000-0000-4000-8000-000000000000',
            'loanOfferId' => 'not-a-uuid',
        ]), $officerToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('customerId', $errors);
        self::assertArrayHasKey('loanOfferId', $errors);

        $inactive = $this->createOffer('Retired Offer');
        $inactive->setIsActive(false);
        $this->em->flush();
        $this->json('POST', '/api/loan-applications', array_merge($valid, [
            'loanOfferId' => (string) $inactive->getId(),
        ]), $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('loanOfferId', $this->decode()['errors']);

        // Create a valid draft, then verify customer cannot be swapped and non-drafts are locked.
        $application = $this->createApplication($officerToken, $customer, $offer);
        $id = $application['id'];

        $this->json('PUT', '/api/loan-applications/'.$id, [
            'customerId' => (string) $otherCustomer->getId(),
        ], $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('customerId', $this->decode()['errors']);

        $this->json('PUT', '/api/loan-applications/'.$id, ['requestedAmount' => '999999.00'], $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('requestedAmount', $this->decode()['errors']);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();

        $this->json('PUT', '/api/loan-applications/'.$id, ['purpose' => 'Changed'], $officerToken);
        self::assertResponseStatusCodeSame(409);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseStatusCodeSame(409);

        $this->client->request('DELETE', '/api/loan-applications/'.$id, server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(409);

        $this->json('POST', '/api/loan-applications/'.$id.'/recommendation', [
            'recommendation' => 'APPROVE',
        ], $officerToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/approve', [], $officerToken);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/loan-applications/not-a-uuid', server: $this->authHeaders($officerToken));
        self::assertResponseStatusCodeSame(404);

        $this->client->request(
            'GET',
            '/api/loan-applications/00000000-0000-4000-8000-000000000000',
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseStatusCodeSame(404);
    }

    public function testCommentsAndCollaterals(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', AppUser::ROLE_LENDING_MANAGER);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');
        $managerToken = $this->login('manager@bank.local');

        $customer = $this->createCustomer($this->user('officer@bank.local'));
        $offer = $this->createOffer('Personal Flex');
        $application = $this->createApplication($officerToken, $customer, $offer);
        $id = $application['id'];
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');

        $this->json('POST', '/api/loan-applications/'.$id.'/collaterals', [
            'type' => 'PROPERTY',
            'description' => 'Apartment in Casablanca',
            'estimatedValue' => '850000.00',
            'currency' => 'mad',
            'pledgedAt' => '2026-12-20',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $payload = $this->decode();
        $collateral = $payload['collateral'];
        $collateralId = $collateral['id'];
        self::assertSame('PROPERTY', $collateral['type']);
        self::assertSame('850000.00', $collateral['estimatedValue']);
        self::assertSame('MAD', $collateral['currency']);
        self::assertSame('PLEDGED', $collateral['status']);
        self::assertSame('2026-12-20', $collateral['pledgedAt']);
        self::assertNull($collateral['releasedAt']);
        self::assertCount(1, $payload['loanApplication']['collaterals']);

        $this->json('POST', '/api/loan-applications/'.$id.'/collaterals', [
            'type' => 'LAND',
            'description' => '',
            'estimatedValue' => '-5',
            'currency' => 'EURO',
            'pledgedAt' => '2026-13-40',
        ], $officerToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        foreach (['type', 'description', 'estimatedValue', 'currency', 'pledgedAt'] as $field) {
            self::assertArrayHasKey($field, $errors, sprintf('Missing collateral error for %s.', $field));
        }

        $this->json('POST', '/api/loan-applications/'.$id.'/collaterals', [
            'type' => 'VEHICLE',
            'description' => 'Van',
            'estimatedValue' => '120000.00',
        ], $analystToken);
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', '/api/loan-applications/'.$id.'/comments', ['body' => 'Client file is complete.'], $analystToken);
        self::assertResponseStatusCodeSame(201);
        $commented = $this->decode();
        self::assertSame('COMMENT', $commented['comment']['type']);
        self::assertSame('analyst@bank.local', $commented['comment']['author']['email']);
        self::assertCount(1, $commented['loanApplication']['comments']);

        $this->json('POST', '/api/loan-applications/'.$id.'/comments', ['body' => '   '], $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('body', $this->decode()['errors']);

        $this->json('PUT', '/api/loan-applications/'.$id.'/collaterals/'.$collateralId, [
            'estimatedValue' => '900000.00',
            'status' => 'RELEASED',
        ], $officerToken);
        self::assertResponseIsSuccessful();
        $updated = $this->decode()['loanApplication']['collaterals'][0];
        self::assertSame('900000.00', $updated['estimatedValue']);
        self::assertSame('RELEASED', $updated['status']);
        self::assertSame($today, $updated['releasedAt']);

        $this->json('PUT', '/api/loan-applications/'.$id.'/collaterals/'.$collateralId, [
            'status' => 'LOST',
        ], $officerToken);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('status', $this->decode()['errors']);

        $this->json('PUT', '/api/loan-applications/'.$id.'/collaterals/00000000-0000-4000-8000-000000000000', [
            'description' => 'Ghost asset',
        ], $officerToken);
        self::assertResponseStatusCodeSame(404);

        // Second draft: collateral can be removed while the application is editable.
        $second = $this->createApplication($officerToken, $customer, $offer, ['purpose' => 'Debt consolidation']);
        $secondId = $second['id'];
        $this->json('POST', '/api/loan-applications/'.$secondId.'/collaterals', [
            'type' => 'DEPOSIT',
            'description' => 'Savings certificate',
            'estimatedValue' => '30000.00',
        ], $officerToken);
        self::assertResponseStatusCodeSame(201);
        $secondCollateralId = $this->decode()['collateral']['id'];

        $this->client->request(
            'DELETE',
            '/api/loan-applications/'.$secondId.'/collaterals/'.$secondCollateralId,
            server: $this->authHeaders($officerToken),
        );
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/loan-applications/'.$secondId, server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->decode()['loanApplication']['collaterals']);

        // Decide the first application, then confirm collateral is locked.
        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();
        $this->json('POST', '/api/loan-applications/'.$id.'/approve', [], $managerToken);
        self::assertResponseIsSuccessful();

        $this->json('POST', '/api/loan-applications/'.$id.'/collaterals', [
            'type' => 'VEHICLE',
            'description' => 'Late asset',
            'estimatedValue' => '50000.00',
        ], $officerToken);
        self::assertResponseStatusCodeSame(409);

        $this->json('PUT', '/api/loan-applications/'.$id.'/collaterals/'.$collateralId, [
            'status' => 'PLEDGED',
        ], $officerToken);
        self::assertResponseStatusCodeSame(409);

        $this->client->request(
            'DELETE',
            '/api/loan-applications/'.$id.'/collaterals/'.$collateralId,
            server: $this->authHeaders($managerToken),
        );
        self::assertResponseStatusCodeSame(409);

        // Comments remain possible after a decision.
        $this->json('POST', '/api/loan-applications/'.$id.'/comments', ['body' => 'Noted for disbursement.'], $managerToken);
        self::assertResponseStatusCodeSame(201);
        self::assertCount(3, $this->decode()['loanApplication']['comments']);
    }

    public function testSubmitRefreshesSnapshotsAndRequiresActiveCustomerAndOffer(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $officerToken = $this->login('officer@bank.local');
        $officer = $this->user('officer@bank.local');
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');

        $application = $this->createApplication($officerToken, $customer, $offer);
        $id = $application['id'];
        self::assertSame('12000.00', $application['monthlyIncomeSnapshot']);

        // Entity managers are reset between HTTP requests, so reload the managed entities.
        $customer = $this->em->find(Customer::class, $customer->getId());
        $offer = $this->em->find(LoanOffer::class, $offer->getId());
        self::assertInstanceOf(Customer::class, $customer);
        self::assertInstanceOf(LoanOffer::class, $offer);
        $customer->setMonthlyIncome('15000.00');
        $customer->setMonthlyDebts('2000.00');
        $customer->setCreditScore(740);
        $offer->setIsActive(false);
        $this->em->flush();

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('loan offer must be active', (string) $this->decode()['message']);

        $offer = $this->em->find(LoanOffer::class, $offer->getId());
        self::assertInstanceOf(LoanOffer::class, $offer);
        $offer->setIsActive(true);
        $this->em->flush();
        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();
        $submitted = $this->decode()['loanApplication'];
        self::assertSame('15000.00', $submitted['monthlyIncomeSnapshot']);
        self::assertSame('2000.00', $submitted['monthlyDebtsSnapshot']);
        self::assertSame(740, $submitted['creditScoreSnapshot']);

        // Archived customer cannot submit an application.
        $archivedCustomer = $this->createCustomer($this->user('officer@bank.local'), 'Omar', 'MA'.bin2hex(random_bytes(4)));
        $archivedCustomer->archive();
        $this->em->flush();
        $blocked = $this->createApplication($officerToken, $archivedCustomer, $offer);
        self::assertStringEndsWith('-00002', $blocked['reference']);

        $this->json('POST', '/api/loan-applications/'.$blocked['id'].'/submit', [], $officerToken);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('customer record must be active', (string) $this->decode()['message']);
    }

    public function testRecommendationValidation(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');

        $customer = $this->createCustomer($this->user('officer@bank.local'));
        $offer = $this->createOffer('Personal Flex');
        $application = $this->createApplication($officerToken, $customer, $offer);
        $id = $application['id'];

        // Not under review yet.
        $this->json('POST', '/api/loan-applications/'.$id.'/recommendation', [
            'recommendation' => 'APPROVE',
        ], $analystToken);
        self::assertResponseStatusCodeSame(409);

        $this->json('POST', '/api/loan-applications/'.$id.'/submit', [], $officerToken);
        $this->json('POST', '/api/loan-applications/'.$id.'/review', [], $analystToken);
        self::assertResponseIsSuccessful();

        $this->json('POST', '/api/loan-applications/'.$id.'/recommendation', [
            'recommendation' => 'MAYBE',
            'score' => 150,
        ], $analystToken);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('recommendation', $errors);
        self::assertArrayHasKey('score', $errors);

        // Without a note, a descriptive recommendation comment is still recorded.
        $this->json('POST', '/api/loan-applications/'.$id.'/recommendation', [
            'recommendation' => 'REJECT',
            'score' => 35,
        ], $analystToken);
        self::assertResponseIsSuccessful();
        $data = $this->decode()['loanApplication'];
        self::assertSame('REJECT', $data['analystRecommendation']);
        self::assertSame(35, $data['analystScore']);
        self::assertCount(1, $data['comments']);
        self::assertSame('RECOMMENDATION', $data['comments'][0]['type']);
        self::assertStringContainsString('REJECT', $data['comments'][0]['body']);
        self::assertStringContainsString('35', $data['comments'][0]['body']);
    }

    public function testListSearchFiltersAndAuthentication(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $officerToken = $this->login('officer@bank.local');
        $analystToken = $this->login('analyst@bank.local');

        $officer = $this->user('officer@bank.local');
        $sara = $this->createCustomer($officer);
        $omar = $this->createCustomer($officer, 'Omar', 'MA'.bin2hex(random_bytes(4)));
        $offer = $this->createOffer('Personal Flex');

        $first = $this->createApplication($officerToken, $sara, $offer);
        $second = $this->createApplication($officerToken, $omar, $offer, [
            'purpose' => 'Business expansion',
            'requestedAmount' => '30000.00',
            'requestedTermMonths' => 36,
        ]);
        $this->json('POST', '/api/loan-applications/'.$first['id'].'/submit', [], $officerToken);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/loan-applications', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);

        $this->client->request('GET', '/api/loan-applications', server: $this->authHeaders($analystToken));
        self::assertResponseIsSuccessful();
        $list = $this->decode();
        self::assertSame(2, $list['pagination']['total']);
        self::assertCount(2, $list['items']);
        self::assertArrayHasKey('customer', $list['items'][0]);
        self::assertArrayHasKey('loanOffer', $list['items'][0]);
        self::assertArrayNotHasKey('comments', $list['items'][0]);

        $this->client->request(
            'GET',
            '/api/loan-applications?status=SUBMITTED',
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseIsSuccessful();
        $filtered = $this->decode();
        self::assertSame(1, $filtered['pagination']['total']);
        self::assertSame($first['id'], $filtered['items'][0]['id']);

        $this->client->request(
            'GET',
            '/api/loan-applications?q='.rawurlencode('Omar'),
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseIsSuccessful();
        $search = $this->decode();
        self::assertSame(1, $search['pagination']['total']);
        self::assertSame($second['id'], $search['items'][0]['id']);

        $this->client->request(
            'GET',
            '/api/loan-applications?q='.rawurlencode($first['reference']),
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);

        $this->client->request(
            'GET',
            '/api/loan-applications?customerId='.$sara->getId(),
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseIsSuccessful();
        $byCustomer = $this->decode();
        self::assertSame(1, $byCustomer['pagination']['total']);
        self::assertSame($first['id'], $byCustomer['items'][0]['id']);

        $this->client->request(
            'GET',
            '/api/loan-applications?status=UNKNOWN',
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('status', $this->decode()['errors']);

        $this->client->request(
            'GET',
            '/api/loan-applications?customerId=not-a-uuid',
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('customerId', $this->decode()['errors']);

        $this->client->request(
            'GET',
            '/api/loan-applications/'.$first['id'],
            server: $this->authHeaders($analystToken),
        );
        self::assertResponseIsSuccessful();
        $detail = $this->decode()['loanApplication'];
        self::assertSame('SUBMITTED', $detail['status']);
        self::assertTrue($detail['permissions']['canReview']);
        self::assertCount(0, $detail['comments']);
        self::assertCount(0, $detail['collaterals']);
    }

    /** @return array<string, mixed> */
    private function createApplication(
        string $token,
        Customer $customer,
        LoanOffer $offer,
        array $overrides = [],
    ): array {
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

        return $application;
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

    private function createCustomer(AppUser $createdBy, string $firstName = 'Sara', ?string $nationalId = null): Customer
    {
        $customer = new Customer();
        $customer->setCreatedBy($createdBy);
        $customer->setFirstName($firstName);
        $customer->setLastName('El Amrani');
        $customer->setDateOfBirth(new \DateTimeImmutable('1992-05-14'));
        $customer->setNationalId($nationalId ?? 'MA'.bin2hex(random_bytes(4)));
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
