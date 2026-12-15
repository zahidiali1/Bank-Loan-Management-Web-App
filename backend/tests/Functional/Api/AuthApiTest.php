<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthApiTest extends WebTestCase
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
        // Reset rate limiter state in test cache.
        try {
            $cachePool = static::getContainer()->get('cache.rate_limiter');
            if (method_exists($cachePool, 'clear')) {
                $cachePool->clear();
            }
        } catch (\Throwable) {
            // ignore if pool not available
        }
    }

    public function testLoginReturnsJwtForActiveUser(): void
    {
        $this->createUser('admin@bank.local', 'Password123!', AppUser::ROLE_ADMIN);

        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'admin@bank.local',
            'password' => 'Password123!',
        ], null, '10.0.0.1');

        self::assertResponseIsSuccessful();
        $payload = $this->decode();
        self::assertFalse($payload['twoFactorRequired']);
        self::assertArrayHasKey('token', $payload);
        self::assertSame('admin@bank.local', $payload['user']['email']);
        self::assertSame(AppUser::ROLE_ADMIN, $payload['user']['role']);
    }

    public function testLoginRejectsInvalidCredentials(): void
    {
        $this->createUser('admin@bank.local', 'Password123!', AppUser::ROLE_ADMIN);

        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'admin@bank.local',
            'password' => 'wrong',
        ], null, '10.0.0.2');

        self::assertResponseStatusCodeSame(401);
        $payload = $this->decode();
        self::assertSame('Invalid credentials.', $payload['message']);
    }

    public function testMeEndpointRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/auth/me', server: ['REMOTE_ADDR' => '10.0.0.20', 'HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testMeReturnsCurrentUser(): void
    {
        $this->createUser('manager@bank.local', 'Password123!', AppUser::ROLE_LENDING_MANAGER);
        $token = $this->loginAndGetToken('manager@bank.local', 'Password123!', '10.0.0.21');

        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->request('GET', '/api/auth/me', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'REMOTE_ADDR' => '10.0.0.22',
            'HTTP_ACCEPT' => 'application/json',
        ]);
        self::assertResponseIsSuccessful();
        $payload = $this->decode();
        self::assertSame('manager@bank.local', $payload['user']['email']);
        self::assertSame(AppUser::ROLE_LENDING_MANAGER, $payload['user']['role']);
    }

    public function testForgotPasswordIsGenericForUnknownEmail(): void
    {
        $this->jsonRequest('POST', '/api/auth/password/forgot', ['email' => 'nobody@example.com'], null, '10.0.0.3');
        self::assertResponseIsSuccessful();
        $payload = $this->decode();
        self::assertStringContainsString('If an active account matches', $payload['message']);
    }

    public function testResetPasswordUpdatesPassword(): void
    {
        $user = $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $plainToken = bin2hex(random_bytes(16));
        $user->setPasswordResetTokenHash(hash('sha256', $plainToken));
        $user->setPasswordResetRequestedAt(new \DateTimeImmutable());
        $this->em->flush();

        $this->jsonRequest('POST', '/api/auth/password/reset', [
            'token' => $plainToken,
            'password' => 'NewPassword123!',
        ], null, '10.0.0.4');
        self::assertResponseIsSuccessful();

        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'officer@bank.local',
            'password' => 'NewPassword123!',
        ], null, '10.0.0.5');
        self::assertResponseIsSuccessful();
    }

    public function testTwoFactorLoginFlow(): void
    {
        $this->createUser('analyst@bank.local', 'Password123!', AppUser::ROLE_CREDIT_ANALYST);

        // First login (no 2FA yet) to get JWT for setup.
        $token = $this->loginAndGetToken('analyst@bank.local', 'Password123!', '10.0.0.10');

        $this->client->request('POST', '/api/auth/2fa/setup', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.10',
        ]);
        self::assertResponseIsSuccessful();
        $setup = $this->decode();
        self::assertNotEmpty($setup['secret']);

        // Enable 2FA by generating a valid TOTP code for the secret.
        $code = $this->totpCode($setup['secret']);
        $this->jsonRequest('POST', '/api/auth/2fa/enable', ['code' => $code], $token, '10.0.0.10');
        self::assertResponseIsSuccessful();

        // Login now requires 2FA.
        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'analyst@bank.local',
            'password' => 'Password123!',
        ], null, '10.0.0.11');
        self::assertResponseIsSuccessful();
        $login = $this->decode();
        self::assertTrue($login['twoFactorRequired']);
        self::assertArrayHasKey('twoFactorToken', $login);

        // Wrong code fails.
        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $login['twoFactorToken'],
            'code' => '000000',
        ], null, '10.0.0.11');
        self::assertResponseStatusCodeSame(401);

        // Correct code succeeds.
        $user = $this->em->getRepository(AppUser::class)->findOneByEmail('analyst@bank.local');
        self::assertNotNull($user);
        $freshCode = $this->totpCode((string) $user->getTotpSecret());
        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $login['twoFactorToken'],
            'code' => $freshCode,
        ], null, '10.0.0.12');
        self::assertResponseIsSuccessful();
        $verified = $this->decode();
        self::assertArrayHasKey('token', $verified);
        self::assertFalse($verified['twoFactorRequired']);
    }

    private function createUser(string $email, string $password, string $role): AppUser
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName(ucfirst(strtolower(str_replace('ROLE_', '', $role))));
        $user->setRole($role);
        $user->setIsActive(true);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPasswordHash($hasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonRequest(string $method, string $uri, array $payload = [], ?string $bearer = null, string $ip = '127.0.0.1'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $ip];
        if (null !== $bearer) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$bearer;
        }
        $this->client->request($method, $uri, server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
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

    private function loginAndGetToken(string $email, string $password, string $ip = '127.0.0.1'): string
    {
        $this->jsonRequest('POST', '/api/auth/login', ['email' => $email, 'password' => $password], null, $ip);
        self::assertResponseIsSuccessful();
        $payload = $this->decode();

        return (string) $payload['token'];
    }

    private function totpCode(string $secret): string
    {
        // RFC6238 TOTP (SHA1, 6 digits, 30s) to avoid depending on internal bundle helpers in tests.
        $period = 30;
        $digits = 6;
        $counter = intdiv(time(), $period);
        $binaryCounter = pack('N2', 0, $counter);
        $key = $this->base32Decode($secret);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0xf;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $bits = '';
        for ($i = 0; $i < strlen($secret); $i++) {
            $val = strpos($alphabet, $secret[$i]);
            if (false === $val) {
                continue;
            }
            $bits .= str_pad(decbin($val), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $bytes .= chr(bindec(substr($bits, $i, 8)));
        }

        return $bytes;
    }
}
