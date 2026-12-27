<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class LoanOfferApiTest extends WebTestCase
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

    public function testManagerCanCreateAndUpdateLoanOffer(): void
    {
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $token = $this->login('manager@bank.local', 'Password123!');

        $this->json('POST', '/api/loan-offers', $this->validPayload(), $token);
        self::assertResponseStatusCodeSame(201);
        $id = $this->decode()['loanOffer']['id'];

        $this->json('PUT', '/api/loan-offers/'.$id, $this->validPayload(['name' => 'Personal Plus', 'maxAmount' => '250000.00']), $token);
        self::assertResponseIsSuccessful();
        self::assertSame('Personal Plus', $this->decode()['loanOffer']['name']);
    }

    public function testLoanOfficerCannotManageOffersButCanView(): void
    {
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $managerToken = $this->login('manager@bank.local', 'Password123!');
        $officerToken = $this->login('officer@bank.local', 'Password123!', '10.0.0.2');

        $this->json('POST', '/api/loan-offers', $this->validPayload(), $managerToken);
        $id = $this->decode()['loanOffer']['id'];

        $this->json('POST', '/api/loan-offers', $this->validPayload(['slug' => 'other']), $officerToken, '10.0.0.2');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/loan-offers', server: $this->authHeaders($officerToken));
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decode()['pagination']['total']);
    }

    public function testOfferCurrencyCanBeChosenAndDefaultsToMad(): void
    {
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $token = $this->login('manager@bank.local', 'Password123!');

        $payload = $this->validPayload();
        unset($payload['currency']);
        $this->json('POST', '/api/loan-offers', $payload, $token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('MAD', $this->decode()['loanOffer']['currency']);
        $defaultId = $this->decode()['loanOffer']['id'];

        $this->json('POST', '/api/loan-offers', $this->validPayload(['slug' => 'usd-offer', 'currency' => 'usd']), $token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('USD', $this->decode()['loanOffer']['currency']);
        $usdId = $this->decode()['loanOffer']['id'];

        $this->json('PUT', '/api/loan-offers/'.$usdId, $this->validPayload(['slug' => 'usd-offer', 'currency' => 'EUR']), $token);
        self::assertResponseIsSuccessful();
        self::assertSame('EUR', $this->decode()['loanOffer']['currency']);

        $this->json('PUT', '/api/loan-offers/'.$defaultId, ['currency' => 'US'], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('currency', $this->decode()['errors']);
    }

    public function testValidationRejectsInvalidRanges(): void
    {
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $token = $this->login('manager@bank.local', 'Password123!');

        $this->json('POST', '/api/loan-offers', $this->validPayload([
            'minAmount' => '50000.00',
            'maxAmount' => '1000.00',
            'minTermMonths' => 24,
            'maxTermMonths' => 12,
        ]), $token);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('minAmount', $errors);
        self::assertArrayHasKey('minTermMonths', $errors);
    }

    /** @return array<string,mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Personal Flex',
            'slug' => 'personal-flex',
            'type' => 'PERSONAL',
            'description' => 'Flexible personal loan.',
            'annualInterestRate' => '7.50',
            'minAmount' => '5000.00',
            'maxAmount' => '200000.00',
            'minTermMonths' => 6,
            'maxTermMonths' => 60,
            'processingFeeRate' => '1.00',
            'processingFeeFixed' => '0.00',
            'minMonthlyIncome' => '4000.00',
            'maxDebtToIncomeRatio' => '40.00',
            'minCreditScore' => 600,
            'minAge' => 21,
            'employmentRequired' => true,
            'collateralRequired' => false,
            'isActive' => true,
        ], $overrides);
    }

    private function createUser(string $email, string $password, string $role): void
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setRole($role);
        $user->setIsActive(true);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPasswordHash($hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();
    }

    private function login(string $email, string $password, string $ip = '127.0.0.1'): string
    {
        static $n = 0;
        $n++;
        $ip = $ip === '127.0.0.1' ? '127.0.0.'.(($n % 200) + 1) : $ip;
        $this->json('POST', '/api/auth/login', ['email' => $email, 'password' => $password], null, $ip);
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

    /** @return array<string,string> */
    private function authHeaders(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'];
    }

    /** @return array<string,mixed> */
    private function decode(): array
    {
        /** @var array<string,mixed> $payload */
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        return $payload;
    }
}
