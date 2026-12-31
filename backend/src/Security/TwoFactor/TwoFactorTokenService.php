<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Creates and verifies the short-lived pending token issued between password and 2FA code.
 *
 * This token is deliberately NOT a JWT: it is signed with a separate HMAC key derived from the
 * application secret, so it can never be accepted by the API's JWT firewall as an access token.
 */
final class TwoFactorTokenService
{
    private const PURPOSE = '2fa_login';
    private const MAX_TOKEN_LENGTH = 2048;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
        private readonly ClockInterface $clock,
    ) {
    }

    public function createPendingToken(AppUser $user, TwoFactorChallenge $challenge): string
    {
        $payload = [
            'purpose' => self::PURPOSE,
            'sub' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'cid' => $challenge->getId()->toRfc4122(),
            'iat' => $this->clock->now()->getTimestamp(),
            'exp' => $challenge->getExpiresAt()->getTimestamp(),
        ];

        $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));

        return $encoded.'.'.$this->sign($encoded);
    }

    /**
     * @return array{purpose:string,sub:string,email:string,cid:string,iat:int,exp:int}
     */
    public function decodePendingToken(string $token): array
    {
        if ('' === $token || strlen($token) > self::MAX_TOKEN_LENGTH) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        $parts = explode('.', $token);
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        [$encoded, $signature] = $parts;
        if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $encoded) || 1 !== preg_match('/^[A-Za-z0-9_-]+$/', $signature)) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        if (!hash_equals($this->sign($encoded), $signature)) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        $json = $this->base64UrlDecode($encoded);
        try {
            $payload = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.', 0, $exception);
        }

        if (!is_array($payload)
            || ($payload['purpose'] ?? null) !== self::PURPOSE
            || !is_string($payload['sub'] ?? null)
            || !is_string($payload['email'] ?? null)
            || !is_string($payload['cid'] ?? null)
            || !is_int($payload['iat'] ?? null)
            || !is_int($payload['exp'] ?? null)
            || !Uuid::isValid($payload['sub'])
            || !Uuid::isValid($payload['cid'])
            || '' === trim($payload['email'])
            || $payload['exp'] <= $this->clock->now()->getTimestamp()
            || $payload['iat'] > $this->clock->now()->getTimestamp() + 60
        ) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        /** @var array{purpose:string,sub:string,email:string,cid:string,iat:int,exp:int} $payload */
        return $payload;
    }

    private function sign(string $encodedPayload): string
    {
        $key = hash_hmac('sha256', 'blm-two-factor-pending-token-v1', $this->secret, true);

        return $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $key, true));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        $padded = $value.($remainder > 0 ? str_repeat('=', 4 - $remainder) : '');
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);
        if (false === $decoded) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.');
        }

        return $decoded;
    }
}
