<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\TwoFactor;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use App\Security\TwoFactor\TwoFactorTokenService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class TwoFactorTokenServiceTest extends TestCase
{
    public function testPendingTokenRoundTripsAndIsNotAJwt(): void
    {
        $clock = new MockClock('2026-12-31 12:00:00');
        $service = new TwoFactorTokenService('unit-test-secret', $clock);
        $user = $this->user();
        $challenge = $this->challenge($user, $clock);

        $token = $service->createPendingToken($user, $challenge);

        self::assertCount(2, explode('.', $token));
        $decoded = $service->decodePendingToken($token);
        self::assertSame('2fa_login', $decoded['purpose']);
        self::assertSame($user->getId()->toRfc4122(), $decoded['sub']);
        self::assertSame($user->getEmail(), $decoded['email']);
        self::assertSame($challenge->getId()->toRfc4122(), $decoded['cid']);
        self::assertSame($clock->now()->getTimestamp(), $decoded['iat']);
        self::assertSame($challenge->getExpiresAt()->getTimestamp(), $decoded['exp']);
    }

    public function testPendingTokenRejectsTamperingAndDifferentSecrets(): void
    {
        $clock = new MockClock('2026-12-31 12:00:00');
        $service = new TwoFactorTokenService('unit-test-secret', $clock);
        $user = $this->user();
        $challenge = $this->challenge($user, $clock);
        $token = $service->createPendingToken($user, $challenge);

        $tampered = substr($token, 0, -1).('A' === substr($token, -1) ? 'B' : 'A');
        $this->expectException(\InvalidArgumentException::class);
        $service->decodePendingToken($tampered);
    }

    public function testPendingTokenRejectsAnotherSecret(): void
    {
        $clock = new MockClock('2026-12-31 12:00:00');
        $user = $this->user();
        $challenge = $this->challenge($user, $clock);
        $token = (new TwoFactorTokenService('secret-a', $clock))->createPendingToken($user, $challenge);

        $this->expectException(\InvalidArgumentException::class);
        (new TwoFactorTokenService('secret-b', $clock))->decodePendingToken($token);
    }

    public function testPendingTokenExpiresWithItsChallenge(): void
    {
        $clock = new MockClock('2026-12-31 12:00:00');
        $service = new TwoFactorTokenService('unit-test-secret', $clock);
        $user = $this->user();
        $token = $service->createPendingToken($user, $this->challenge($user, $clock));

        $clock->sleep(601);

        $this->expectException(\InvalidArgumentException::class);
        $service->decodePendingToken($token);
    }

    public function testJwtShapedTokensAreRejected(): void
    {
        $clock = new MockClock('2026-12-31 12:00:00');
        $service = new TwoFactorTokenService('unit-test-secret', $clock);

        $this->expectException(\InvalidArgumentException::class);
        $service->decodePendingToken('eyJhbGciOiJSUzI1NiJ9.eyJlbWFpbCI6InRlc3RAZXhhbXBsZS5jb20ifQ.signature');
    }

    private function user(): AppUser
    {
        $user = new AppUser();
        $user->setEmail('analyst@bank.local');
        $user->setFirstName('Test');
        $user->setLastName('Analyst');

        return $user;
    }

    private function challenge(AppUser $user, MockClock $clock): TwoFactorChallenge
    {
        return new TwoFactorChallenge(
            $user,
            TwoFactorChallenge::PURPOSE_LOGIN,
            'hashed-code',
            $clock->now()->modify('+10 minutes'),
            5,
            $clock->now(),
        );
    }
}
