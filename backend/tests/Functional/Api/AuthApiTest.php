<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthApiTest extends WebTestCase
{
    use MailerAssertionsTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private static int $ipCounter = 100;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        Clock::set(new NativeClock());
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

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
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

    public function testEmailTwoFactorCanBeEnabledLoginVerifiedResentAndDisabled(): void
    {
        $this->createUser('analyst@bank.local', 'Password123!', AppUser::ROLE_CREDIT_ANALYST);
        $token = $this->loginAndGetToken('analyst@bank.local', 'Password123!', $this->ip());

        $this->jsonRequest('GET', '/api/account/settings', [], $token, $this->ip());
        self::assertResponseIsSuccessful();
        self::assertFalse($this->decode()['user']['twoFactorEnabled']);

        // Account two-factor endpoints require authentication.
        $this->jsonRequest('POST', '/api/account/2fa/enable/request', ['password' => 'Password123!'], null, $this->ip());
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);

        // Enabling requires the current password.
        $this->jsonRequest('POST', '/api/account/2fa/enable/request', ['password' => 'wrong'], $token, $this->ip());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('password', $this->decode()['errors']);

        $this->jsonRequest('POST', '/api/account/2fa/enable/request', ['password' => 'Password123!'], $token, $this->ip());
        self::assertResponseIsSuccessful();
        $setupResponse = (string) $this->client->getResponse()->getContent();
        $setup = $this->decode();
        self::assertSame(60, $setup['resendAfterSeconds']);
        self::assertGreaterThan(500, $setup['expiresInSeconds']);
        $enableCode = $this->latestEmailCode('analyst@bank.local');
        self::assertStringNotContainsString($enableCode, $setupResponse);

        // Only a one-way hash of the code is persisted.
        $storedHash = (string) $this->em->getConnection()->fetchOne(
            "SELECT code_hash FROM two_factor_challenge WHERE purpose = 'ENABLE' ORDER BY created_at DESC LIMIT 1",
        );
        self::assertNotSame('', $storedHash);
        self::assertNotSame($enableCode, $storedHash);
        self::assertStringNotContainsString($enableCode, $storedHash);
        self::assertGreaterThan(30, strlen($storedHash));

        // A wrong code does not enable 2FA and does not leak whether the code exists.
        $wrongEnableCode = '000000' === $enableCode ? '999999' : '000000';
        $this->jsonRequest('POST', '/api/account/2fa/enable/confirm', ['code' => $wrongEnableCode], $token, $this->ip());
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Invalid or expired verification code.', $this->decode()['message']);

        $this->jsonRequest('POST', '/api/account/2fa/enable/confirm', ['code' => $enableCode], $token, $this->ip());
        self::assertResponseIsSuccessful();
        $enabled = $this->decode();
        self::assertTrue($enabled['enabled']);
        self::assertTrue($enabled['user']['twoFactorEnabled']);

        // Password login now stops before issuing an access token.
        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'analyst@bank.local',
            'password' => 'Password123!',
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $login = $this->decode();
        self::assertTrue($login['twoFactorRequired']);
        self::assertArrayNotHasKey('token', $login);
        self::assertNotEmpty($login['twoFactorToken']);
        self::assertStringContainsString('***@bank.local', $login['maskedEmail']);
        $loginCode = $this->latestEmailCode('analyst@bank.local');

        // The pending token is not a JWT and cannot be used as an API access token.
        $this->jsonRequest('GET', '/api/auth/me', [], $login['twoFactorToken'], $this->ip());
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);

        $wrongLoginCode = '000000' === $loginCode ? '999999' : '000000';
        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $login['twoFactorToken'],
            'code' => $wrongLoginCode,
        ], null, $this->ip());
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Invalid or expired verification code.', $this->decode()['message']);

        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $login['twoFactorToken'],
            'code' => $loginCode,
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $verified = $this->decode();
        self::assertArrayHasKey('token', $verified);
        self::assertFalse($verified['twoFactorRequired']);
        self::assertTrue($verified['user']['twoFactorEnabled']);

        // Codes and pending tokens are single-use.
        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $login['twoFactorToken'],
            'code' => $loginCode,
        ], null, $this->ip());
        self::assertResponseStatusCodeSame(401);

        // Resend is throttled by a server-side cooldown and issues a fresh pending token.
        $clock = new MockClock('2026-12-31 12:00:00');
        Clock::set($clock);
        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'analyst@bank.local',
            'password' => 'Password123!',
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $secondLogin = $this->decode();
        self::assertTrue($secondLogin['twoFactorRequired']);
        $this->latestEmailCode('analyst@bank.local');

        $this->jsonRequest('POST', '/api/auth/2fa/resend', ['token' => $secondLogin['twoFactorToken']], null, $this->ip());
        self::assertResponseStatusCodeSame(429);
        $throttled = $this->decode();
        self::assertGreaterThan(0, $throttled['retryAfterSeconds']);
        self::assertArrayNotHasKey('twoFactorToken', $throttled);

        $clock->sleep(61);
        $this->jsonRequest('POST', '/api/auth/2fa/resend', ['token' => $secondLogin['twoFactorToken']], null, $this->ip());
        self::assertResponseIsSuccessful();
        $resent = $this->decode();
        self::assertTrue($resent['twoFactorRequired']);
        self::assertNotSame($secondLogin['twoFactorToken'], $resent['twoFactorToken']);
        self::assertSame(60, $resent['resendAfterSeconds']);
        $resentCode = $this->latestEmailCode('analyst@bank.local');

        // The previous pending token is invalidated by the resend.
        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $secondLogin['twoFactorToken'],
            'code' => $resentCode,
        ], null, $this->ip());
        self::assertResponseStatusCodeSame(401);

        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $resent['twoFactorToken'],
            'code' => $resentCode,
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $resentVerified = $this->decode();
        self::assertArrayHasKey('token', $resentVerified);
        $accessToken = (string) $resentVerified['token'];

        // Disabling also requires the current password and a fresh emailed code.
        $this->jsonRequest('POST', '/api/account/2fa/disable/request', ['password' => 'wrong'], $accessToken, $this->ip());
        self::assertResponseStatusCodeSame(422);

        $this->jsonRequest('POST', '/api/account/2fa/disable/request', ['password' => 'Password123!'], $accessToken, $this->ip());
        self::assertResponseIsSuccessful();
        $disableCode = $this->latestEmailCode('analyst@bank.local');

        $this->jsonRequest('POST', '/api/account/2fa/disable/confirm', ['code' => $disableCode], $accessToken, $this->ip());
        self::assertResponseIsSuccessful();
        $disabled = $this->decode();
        self::assertFalse($disabled['enabled']);
        self::assertFalse($disabled['user']['twoFactorEnabled']);

        // Password login is direct again once 2FA is disabled.
        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'analyst@bank.local',
            'password' => 'Password123!',
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $directLogin = $this->decode();
        self::assertFalse($directLogin['twoFactorRequired']);
        self::assertArrayHasKey('token', $directLogin);
    }

    public function testEmailTwoFactorLocksAfterFiveFailedCodesAndRejectsTamperedTokens(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->loginAndGetToken('officer@bank.local', 'Password123!', $this->ip());

        $this->jsonRequest('POST', '/api/account/2fa/enable/request', ['password' => 'Password123!'], $token, $this->ip());
        self::assertResponseIsSuccessful();
        $enableCode = $this->latestEmailCode('officer@bank.local');
        $this->jsonRequest('POST', '/api/account/2fa/enable/confirm', ['code' => $enableCode], $token, $this->ip());
        self::assertResponseIsSuccessful();

        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'officer@bank.local',
            'password' => 'Password123!',
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $login = $this->decode();
        $code = $this->latestEmailCode('officer@bank.local');
        $pendingToken = (string) $login['twoFactorToken'];

        // A tampered pending token is rejected before touching the challenge.
        $tampered = substr($pendingToken, 0, -1).('A' === substr($pendingToken, -1) ? 'B' : 'A');
        $this->jsonRequest('POST', '/api/auth/2fa/verify', ['token' => $tampered, 'code' => $code], null, $this->ip());
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Invalid or expired two-factor token.', $this->decode()['message']);

        $wrongCode = '000000' === $code ? '999999' : '000000';
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->jsonRequest('POST', '/api/auth/2fa/verify', ['token' => $pendingToken, 'code' => $wrongCode], null, $this->ip());
            self::assertResponseStatusCodeSame(401);
            self::assertSame('Invalid or expired verification code.', $this->decode()['message']);
        }

        // The challenge is locked after five failures, so even the real code is rejected.
        $this->jsonRequest('POST', '/api/auth/2fa/verify', ['token' => $pendingToken, 'code' => $code], null, $this->ip());
        self::assertResponseStatusCodeSame(401);

        // A fresh login starts a new challenge and succeeds.
        $this->jsonRequest('POST', '/api/auth/login', [
            'email' => 'officer@bank.local',
            'password' => 'Password123!',
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        $freshLogin = $this->decode();
        self::assertTrue($freshLogin['twoFactorRequired']);
        $freshCode = $this->latestEmailCode('officer@bank.local');

        $this->jsonRequest('POST', '/api/auth/2fa/verify', [
            'token' => $freshLogin['twoFactorToken'],
            'code' => $freshCode,
        ], null, $this->ip());
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('token', $this->decode());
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

    private function latestEmailCode(string $recipient): string
    {
        $messages = self::getMailerMessages();
        self::assertNotEmpty($messages, 'Expected a two-factor verification email to be sent.');
        $email = $messages[array_key_last($messages)];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($recipient, $email->getTo()[0]->getAddress());
        self::assertStringContainsString('Bank & Loan Management', (string) $email->getTextBody());

        $text = (string) $email->getTextBody();
        self::assertSame(1, preg_match('/\b(\d{6})\b/', $text, $matches), 'Expected a 6-digit code in the email.');

        return $matches[1];
    }

    private function ip(): string
    {
        $n = self::$ipCounter++;

        return '10.77.'.intdiv($n, 250).'.'.($n % 250 + 1);
    }
}
