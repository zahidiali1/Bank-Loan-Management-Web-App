<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CustomerApiTest extends WebTestCase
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

    public function testOfficerCanCreateAndListCustomers(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->json('POST', '/api/customers', $this->validPayload(), $token);
        self::assertResponseStatusCodeSame(201);
        $created = $this->decode();
        self::assertSame('Sara', $created['customer']['firstName']);
        self::assertSame('ACTIVE', $created['customer']['status']);

        $this->client->request('GET', '/api/customers', server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        $list = $this->decode();
        self::assertSame(1, $list['pagination']['total']);
        self::assertSame('MA123456', $list['items'][0]['nationalId']);
    }

    public function testValidationAndDuplicateNationalId(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->json('POST', '/api/customers', ['firstName' => ''], $token);
        self::assertResponseStatusCodeSame(422);

        $this->json('POST', '/api/customers', $this->validPayload(), $token);
        self::assertResponseStatusCodeSame(201);

        $this->json('POST', '/api/customers', $this->validPayload(['email' => 'other@example.com']), $token);
        self::assertResponseStatusCodeSame(422);
        $payload = $this->decode();
        self::assertArrayHasKey('nationalId', $payload['errors']);
    }

    public function testAnalystCannotCreateButCanViewAndManagerCanArchive(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $this->createUser('analyst@bank.local', 'Password123!', AppUser::ROLE_CREDIT_ANALYST);
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $officerToken = $this->login('officer@bank.local', 'Password123!');
        $analystToken = $this->login('analyst@bank.local', 'Password123!', '10.0.0.2');
        $managerToken = $this->login('manager@bank.local', 'Password123!', '10.0.0.3');

        $this->json('POST', '/api/customers', $this->validPayload(), $officerToken);
        $id = $this->decode()['customer']['id'];

        $this->json('POST', '/api/customers', $this->validPayload(['nationalId' => 'MA999999']), $analystToken, '10.0.0.2');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/customers/'.$id, server: $this->authHeaders($analystToken));
        self::assertResponseIsSuccessful();

        $this->json('POST', '/api/customers/'.$id.'/archive', [], $managerToken, '10.0.0.3');
        self::assertResponseIsSuccessful();
        self::assertSame('ARCHIVED', $this->decode()['customer']['status']);
    }

    /** @return array<string,mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'firstName' => 'Sara',
            'lastName' => 'El Amrani',
            'email' => 'sara@example.com',
            'phone' => '+212600000001',
            'dateOfBirth' => '1992-05-14',
            'nationalId' => 'MA123456',
            'addressLine1' => '10 Rue Atlas',
            'city' => 'Casablanca',
            'country' => 'Morocco',
            'employmentStatus' => 'EMPLOYED',
            'monthlyIncome' => '12000.00',
            'monthlyDebts' => '1500.00',
            'creditScore' => 720,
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
