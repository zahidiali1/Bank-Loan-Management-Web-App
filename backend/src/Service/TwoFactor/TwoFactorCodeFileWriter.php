<?php

declare(strict_types=1);

namespace App\Service\TwoFactor;

use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mirrors outgoing two-factor codes into plain-text files for local development.
 *
 * Disabled outside the dev environment so production codes are never written in clear text.
 */
final class TwoFactorCodeFileWriter
{
    public function __construct(
        #[Autowire('%app.two_factor_capture_dir%')]
        private readonly string $directory,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $mailerDsn,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isEnabled(): bool
    {
        return 'dev' === $this->environment;
    }

    public function usesSmtp(): bool
    {
        $scheme = strtolower((string) parse_url(trim($this->mailerDsn), PHP_URL_SCHEME));

        return in_array($scheme, ['smtp', 'smtps'], true);
    }

    public function write(
        string $recipientEmail,
        string $subject,
        string $code,
        bool $sentBySmtp,
        int $expiresInMinutes,
    ): ?string {
        if (!$this->isEnabled()) {
            return null;
        }

        try {
            if (!is_dir($this->directory)
                && !@mkdir($this->directory, 0o700, true)
                && !is_dir($this->directory)
            ) {
                throw new \RuntimeException('Unable to create the two-factor capture directory.');
            }

            $sentAt = $this->clock->now();
            $safeEmail = preg_replace('/[^A-Za-z0-9@._+-]+/', '_', $recipientEmail) ?: 'unknown';
            $baseName = sprintf('%s_%s', $sentAt->format('Y-m-d_H-i-s'), $safeEmail);
            $path = $this->directory.'/'.$baseName.'.txt';
            $suffix = 2;
            while (file_exists($path)) {
                $path = $this->directory.'/'.$baseName.'_'.$suffix.'.txt';
                ++$suffix;
            }

            $content = sprintf(
                "To: %s\nSubject: %s\nSent by SMTP: %s\n\nYour Bank & Loan Management verification code is: %s\n\nThis code expires in %d minutes.\n",
                $recipientEmail,
                $subject,
                $sentBySmtp ? 'yes' : 'no',
                $code,
                $expiresInMinutes,
            );
            if (false === @file_put_contents($path, $content, LOCK_EX)) {
                throw new \RuntimeException('Unable to write the two-factor capture file.');
            }
            @chmod($path, 0o600);

            return $path;
        } catch (\Throwable $exception) {
            $this->logger->warning('Unable to write the development two-factor code capture file.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
