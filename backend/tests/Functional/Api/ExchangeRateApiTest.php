<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ExchangeRateApiTest extends WebTestCase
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

    public function testExchangeRatesRequireAuthentication(): void
    {
        $this->client->request('GET', '/api/exchange-rates', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testExchangeRatesFallBackToBundledSnapshotInTests(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->client->request('GET', '/api/exchange-rates', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ACCEPT' => 'application/json',
        ]);
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('USD', $payload['base']);
        self::assertSame('fallback', $payload['source']);
        self::assertSame(1.0, (float) $payload['rates']['USD']);
        self::assertGreaterThan(0, $payload['rates']['MAD']);
        self::assertGreaterThan(0, $payload['rates']['EUR']);
        self::assertNotEmpty($payload['fetchedAt']);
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

    private function login(string $email, string $password): string
    {
        $this->client->request('POST', '/api/auth/login', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '10.8.0.1',
        ], content: json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{token:string} $payload */
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $payload['token'];
    }
}
