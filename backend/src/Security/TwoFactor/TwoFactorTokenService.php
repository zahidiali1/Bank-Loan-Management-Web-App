<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\AppUser;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;

final class TwoFactorTokenService
{
    public function __construct(
        private readonly JWTEncoderInterface $jwtEncoder,
    ) {
    }

    public function createPendingToken(AppUser $user): string
    {
        $now = time();

        return $this->jwtEncoder->encode([
            'email' => $user->getEmail(),
            'purpose' => '2fa_pending',
            'iat' => $now,
            'exp' => $now + 300,
        ]);
    }

    /**
     * @return array{email:string,purpose:string,iat:int,exp:int}
     */
    public function decodePendingToken(string $token): array
    {
        try {
            $payload = $this->jwtEncoder->decode($token);
        } catch (JWTDecodeFailureException $exception) {
            throw new \InvalidArgumentException('Invalid or expired two-factor token.', 0, $exception);
        }

        if (($payload['purpose'] ?? null) !== '2fa_pending' || !is_string($payload['email'] ?? null)) {
            throw new \InvalidArgumentException('Invalid two-factor token.');
        }

        return $payload;
    }
}
