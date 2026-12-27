<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountSettingsApiTest extends WebTestCase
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
        foreach ($this->filesToCleanup as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testUserCanUpdatePreferencesButNotReadOnlyProfileFields(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->client->request('GET', '/api/account/settings', server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        $user = $this->decode()['user'];
        self::assertSame('en', $user['language']);
        self::assertSame('MAD', $user['displayCurrency']);
        self::assertSame('IN_APP', $user['notificationChannel']);
        self::assertSame('Loan Officer', $user['jobTitle']);
        self::assertStringContainsString('loan applications', $user['jobResponsibilities']);

        $this->json('PATCH', '/api/account/settings', [
            'language' => 'ary',
            'displayCurrency' => 'eur',
            'notificationChannel' => 'both',
            'email' => 'hacker@example.com',
            'phone' => '+000000000',
            'firstName' => 'Changed',
            'role' => AppUser::ROLE_ADMIN,
        ], $token);
        self::assertResponseIsSuccessful();
        $updated = $this->decode()['user'];
        self::assertSame('ary', $updated['language']);
        self::assertSame('EUR', $updated['displayCurrency']);
        self::assertSame('BOTH', $updated['notificationChannel']);
        self::assertSame('officer@bank.local', $updated['email']);
        self::assertSame('+212600000013', $updated['phone']);
        self::assertSame('Olivia', $updated['firstName']);
        self::assertSame(AppUser::ROLE_LOAN_OFFICER, $updated['role']);

        $this->ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->request('GET', '/api/auth/me', server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        self::assertSame('EUR', $this->decode()['user']['displayCurrency']);
        self::assertSame('ary', $this->decode()['user']['language']);
        self::assertSame('BOTH', $this->decode()['user']['notificationChannel']);
    }

    public function testPreferencesAreValidated(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->json('PATCH', '/api/account/settings', [
            'language' => 'not-a-language',
            'displayCurrency' => 'EURO',
            'notificationChannel' => 'pigeon',
        ], $token);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->decode()['errors'];
        self::assertArrayHasKey('language', $errors);
        self::assertArrayHasKey('displayCurrency', $errors);
        self::assertArrayHasKey('notificationChannel', $errors);
    }

    public function testSettingsRequireAuthentication(): void
    {
        $this->client->request('GET', '/api/account/settings', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testAvatarUploadReplacesAndDeletesProfilePicture(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $png = $this->makePng();
        $this->client->request('POST', '/api/account/avatar', [], ['avatar' => $png], $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        $user = $this->decode()['user'];
        self::assertNotNull($user['profilePictureUrl']);
        $relative = (string) parse_url((string) $user['profilePictureUrl'], PHP_URL_PATH);
        self::assertStringStartsWith('/uploads/avatars/', $relative);
        $firstFile = static::getContainer()->getParameter('kernel.project_dir').'/public'.$relative;
        self::assertFileExists($firstFile);
        $this->filesToCleanup[] = $firstFile;

        $second = $this->makePng();
        $this->client->request('POST', '/api/account/avatar', [], ['avatar' => $second], $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        $secondUrl = (string) $this->decode()['user']['profilePictureUrl'];
        $secondPath = static::getContainer()->getParameter('kernel.project_dir').'/public'.parse_url($secondUrl, PHP_URL_PATH);
        self::assertFileExists($secondPath);
        self::assertFileDoesNotExist($firstFile);
        $this->filesToCleanup[] = $secondPath;

        $this->client->request('DELETE', '/api/account/avatar', server: $this->authHeaders($token));
        self::assertResponseIsSuccessful();
        self::assertNull($this->decode()['user']['profilePictureUrl']);
        self::assertFileDoesNotExist($secondPath);
    }

    public function testAvatarUploadRejectsInvalidFiles(): void
    {
        $this->createUser('officer@bank.local', 'Password123!', AppUser::ROLE_LOAN_OFFICER);
        $token = $this->login('officer@bank.local', 'Password123!');

        $this->client->request('POST', '/api/account/avatar', [], [], $this->authHeaders($token));
        self::assertResponseStatusCodeSame(422);

        $text = tempnam(sys_get_temp_dir(), 'avatar');
        self::assertIsString($text);
        file_put_contents($text, 'not an image');
        $this->filesToCleanup[] = $text;
        $file = new UploadedFile($text, 'avatar.txt', 'text/plain', null, true);
        $this->client->request('POST', '/api/account/avatar', [], ['avatar' => $file], $this->authHeaders($token));
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('avatar', $this->decode()['errors']);
    }

    private function makePng(): UploadedFile
    {
        $base = tempnam(sys_get_temp_dir(), 'avatar');
        self::assertIsString($base);
        $path = $base.'.png';
        rename($base, $path);
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=', true);
        file_put_contents($path, $bytes);
        $this->filesToCleanup[] = $path;

        return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
    }

    private function createUser(string $email, string $password, string $role): AppUser
    {
        $user = new AppUser();
        $user->setEmail($email);
        $user->setFirstName('Olivia');
        $user->setLastName('Officer');
        $user->setPhone('+212600000013');
        $user->setRole($role);
        $user->setIsActive(true);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPasswordHash($hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function login(string $email, string $password, string $ip = '127.0.0.1'): string
    {
        static $n = 0;
        $n++;
        $ip = $ip === '127.0.0.1' ? '10.9.0.'.(($n % 200) + 1) : $ip;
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
