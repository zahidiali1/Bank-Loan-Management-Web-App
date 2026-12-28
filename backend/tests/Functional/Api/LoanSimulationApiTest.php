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

final class LoanSimulationApiTest extends WebTestCase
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

    public function testOfficerCanSimulateAndCompare(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local');
        $officer = $this->em->getRepository(AppUser::class)->findOneBy(['email' => 'officer@bank.local']);
        $customer = $this->createCustomer($officer);
        $offer = $this->createOffer('Personal Flex');
        $this->createOffer('Home Prime', 'HOME');

        $this->json('POST', '/api/loan-simulations', [
            'customerId' => (string) $customer->getId(),
            'offerId' => (string) $offer->getId(),
            'amount' => '20000.00',
            'termMonths' => 24,
        ], $token);
        self::assertResponseIsSuccessful();
        $data = $this->decode();
        self::assertTrue($data['eligibility']['eligible']);
        self::assertSame('MAD', $data['offer']['currency']);
        self::assertArrayHasKey('monthlyPayment', $data['calculation']);
        self::assertCount(24, $data['schedule']);
        self::assertSame('0.00', $data['schedule'][23]['remainingBalance']);

        $this->json('POST', '/api/loan-simulations/compare', [
            'customerId' => (string) $customer->getId(),
            'amount' => '20000.00',
            'termMonths' => 24,
        ], $token);
        self::assertResponseIsSuccessful();
        $data = $this->decode();
        self::assertCount(2, $data['items']);
        self::assertSame('MAD', $data['items'][0]['offer']['currency']);
        self::assertTrue($data['items'][0]['eligible']);
        self::assertArrayHasKey('reasons', $data['items'][0]);
    }

    public function testIneligibleSimulationReturnsReasonsAndStillCalculates(): void
    {
        $this->createUser('analyst@bank.local', AppUser::ROLE_CREDIT_ANALYST);
        $token = $this->login('analyst@bank.local');
        $analyst = $this->em->getRepository(AppUser::class)->findOneBy(['email' => 'analyst@bank.local']);
        $customer = $this->createCustomer($analyst);
        $customer->setMonthlyIncome('1000.00');
        $this->em->flush();
        $offer = $this->createOffer('Personal Flex');

        $this->json('POST', '/api/loan-simulations', [
            'customerId' => (string) $customer->getId(),
            'offerId' => (string) $offer->getId(),
            'amount' => '20000.00',
            'termMonths' => 24,
        ], $token);
        self::assertResponseIsSuccessful();
        $data = $this->decode();
        self::assertFalse($data['eligibility']['eligible']);
        $codes = array_column($data['eligibility']['reasons'], 'code');
        self::assertContains('MIN_MONTHLY_INCOME', $codes);
        self::assertArrayHasKey('monthlyPayment', $data['calculation']);
    }

    public function testValidationRejectsMissingAndInvalidInput(): void
    {
        $this->createUser('officer@bank.local', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local');

        $this->json('POST', '/api/loan-simulations', [], $token);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('customerId', $errors);
        self::assertArrayHasKey('amount', $errors);
        self::assertArrayHasKey('termMonths', $errors);
    }

    public function testAuthenticationIsRequired(): void
    {
        $this->json('POST', '/api/loan-simulations', [
            'customerId' => '01a288b7-ddf9-728a-bb24-eb33ef02c1f8',
            'offerId' => '01a288b7-ddf9-728a-bb24-eb33ef02c1f9',
            'amount' => '1000.00',
            'termMonths' => 12,
        ]);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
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

    private function createCustomer(?AppUser $createdBy): Customer
    {
        $customer = new Customer();
        if ($createdBy instanceof AppUser) {
            $customer->setCreatedBy($createdBy);
        }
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

    private function createOffer(string $name, string $type = LoanOffer::TYPE_PERSONAL): LoanOffer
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

    private function login(string $email, string $ip = '127.0.0.1'): string
    {
        static $n = 0;
        ++$n;
        $ip = $ip === '127.0.0.1' ? '127.0.0.'.(($n % 200) + 1) : $ip;
        $this->json('POST', '/api/auth/login', ['email' => $email, 'password' => 'Password123!'], null, $ip);
        self::assertResponseIsSuccessful();

        return (string) $this->decode()['token'];
    }

    /** @param array<string,mixed> $payload */
    private function json(string $method, string $uri, array $payload, ?string $token = null, string $ip = '127.0.0.1'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $ip];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string,mixed> */
    private function decode(): array
    {
        /** @var array<string,mixed> $payload */
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }
}
