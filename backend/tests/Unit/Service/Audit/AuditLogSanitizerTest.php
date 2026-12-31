<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Audit;

use App\Service\Audit\AuditLogSanitizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class AuditLogSanitizerTest extends TestCase
{
    public function testRedactsSensitiveKeysAtEveryNestingLevel(): void
    {
        $sanitizer = new AuditLogSanitizer();

        $result = $sanitizer->sanitize([
            'email' => 'officer@bank.local',
            'passwordHash' => '$2y$13$secret-hash',
            'new_password' => 'plain-secret',
            'codeHash' => '$2y$04$not-a-real-code-hash',
            'twoFactorCode' => '123456',
            'resetToken' => 'token-value',
            'api_key' => 'key-value',
            'Authorization' => 'Bearer abc',
            'nested' => [
                'displayCurrency' => 'MAD',
                'clientSecret' => 'shh',
                'list' => [['access_token' => 'abc', 'name' => 'Safe']],
            ],
        ]);

        self::assertSame('officer@bank.local', $result['email']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['passwordHash']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['new_password']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['codeHash']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['twoFactorCode']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['resetToken']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['api_key']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['Authorization']);
        self::assertSame('MAD', $result['nested']['displayCurrency']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['nested']['clientSecret']);
        self::assertSame(AuditLogSanitizer::REDACTED, $result['nested']['list'][0]['access_token']);
        self::assertSame('Safe', $result['nested']['list'][0]['name']);
    }

    public function testNormalizesDatesEnumsUuidsAndScalarsForJsonStorage(): void
    {
        $sanitizer = new AuditLogSanitizer();
        $uuid = Uuid::fromString('01a288b7-ddd9-7280-bb24-eb33ef75f448');

        $result = $sanitizer->sanitize([
            'status' => 'ACTIVE',
            'amount' => '12000.00',
            'count' => 3,
            'active' => true,
            'nothing' => null,
            'createdAt' => new \DateTimeImmutable('2026-12-31T10:15:00+00:00'),
            'id' => $uuid,
            'target' => new class () implements \Stringable {
                public function __toString(): string
                {
                    return 'custom-value';
                }
            },
        ]);

        self::assertSame('ACTIVE', $result['status']);
        self::assertSame('12000.00', $result['amount']);
        self::assertSame(3, $result['count']);
        self::assertTrue($result['active']);
        self::assertNull($result['nothing']);
        self::assertSame('2026-12-31T10:15:00+00:00', $result['createdAt']);
        self::assertSame('01a288b7-ddd9-7280-bb24-eb33ef75f448', $result['id']);
        self::assertSame('custom-value', $result['target']);
        self::assertSame(
            $result,
            json_decode((string) json_encode($result, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function testLeavesOrdinaryFieldNamesUntouched(): void
    {
        $sanitizer = new AuditLogSanitizer();

        self::assertFalse($sanitizer->isSensitiveKey('status'));
        self::assertFalse($sanitizer->isSensitiveKey('isTwoFactorEnabled'));
        self::assertFalse($sanitizer->isSensitiveKey('monthlyIncome'));
        self::assertTrue($sanitizer->isSensitiveKey('password_hash'));
        self::assertTrue($sanitizer->isSensitiveKey('refreshToken'));
        self::assertTrue($sanitizer->isSensitiveKey('codeHash'));
        self::assertTrue($sanitizer->isSensitiveKey('two_factor_code'));
    }
}
