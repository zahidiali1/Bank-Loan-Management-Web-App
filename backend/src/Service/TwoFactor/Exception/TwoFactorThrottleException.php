<?php

declare(strict_types=1);

namespace App\Service\TwoFactor\Exception;

final class TwoFactorThrottleException extends \RuntimeException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct('Please wait before requesting another code.');
    }
}
