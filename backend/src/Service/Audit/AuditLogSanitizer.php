<?php

declare(strict_types=1);

namespace App\Service\Audit;

use Symfony\Component\Uid\Uuid;

/**
 * Normalizes audit snapshots into JSON-safe values and redacts secrets.
 */
final class AuditLogSanitizer
{
    public const REDACTED = '[REDACTED]';

    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'secret',
        'token',
        'apikey',
        'authorization',
        'codehash',
        'verificationcode',
        'twofactorcode',
    ];

    /**
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    public function sanitize(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            $clean[$key] = is_string($key) && $this->isSensitiveKey($key)
                ? self::REDACTED
                : $this->sanitizeValue($value);
        }

        return $clean;
    }

    public function sanitizeValue(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \UnitEnum) {
            return $value->name;
        }
        if ($value instanceof Uuid) {
            return $value->toRfc4122();
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }
        if (is_array($value)) {
            return $this->sanitize($value);
        }
        if (is_object($value)) {
            return '[object]';
        }
        if (is_resource($value)) {
            return '[resource]';
        }

        return $value;
    }

    public function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace(['_', '-', ' '], '', $key));
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
