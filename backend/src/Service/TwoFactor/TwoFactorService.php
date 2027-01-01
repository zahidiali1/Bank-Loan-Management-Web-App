<?php

declare(strict_types=1);

namespace App\Service\TwoFactor;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use App\Repository\TwoFactorChallengeRepository;
use App\Service\TwoFactor\Exception\InvalidTwoFactorChallengeException;
use App\Service\TwoFactor\Exception\TwoFactorDeliveryException;
use App\Service\TwoFactor\Exception\TwoFactorThrottleException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

/**
 * Issues and verifies short-lived, single-use email codes for two-factor authentication.
 *
 * Only a one-way hash of each code is stored. Plain codes exist in memory long enough to be
 * emailed and are never logged, persisted or returned by the API.
 */
final class TwoFactorService
{
    public const CODE_TTL_SECONDS = 600;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TwoFactorChallengeRepository $challenges,
        private readonly PasswordHasherFactoryInterface $passwordHashers,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly TwoFactorCodeFileWriter $codeFiles,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock,
        #[Autowire('%env(MAILER_FROM_ADDRESS)%')]
        private readonly string $fromAddress,
    ) {
    }

    public function requestLoginChallenge(AppUser $user): TwoFactorChallenge
    {
        return $this->createAndSendChallenge($user, TwoFactorChallenge::PURPOSE_LOGIN);
    }

    public function resendLoginChallenge(AppUser $user, string $challengeId): TwoFactorChallenge
    {
        $now = $this->clock->now();
        $challenge = $this->findActiveChallenge($user, TwoFactorChallenge::PURPOSE_LOGIN, $challengeId, $now);
        if (null === $challenge) {
            throw new InvalidTwoFactorChallengeException('Invalid or expired two-factor challenge.');
        }

        $wait = $this->resendWaitSeconds($challenge, $now);
        if ($wait > 0) {
            throw new TwoFactorThrottleException($wait);
        }

        return $this->createAndSendChallenge($user, TwoFactorChallenge::PURPOSE_LOGIN, $now);
    }

    public function requestAccountChallenge(AppUser $user, string $purpose): TwoFactorChallenge
    {
        if (!in_array($purpose, [TwoFactorChallenge::PURPOSE_ENABLE, TwoFactorChallenge::PURPOSE_DISABLE], true)) {
            throw new \InvalidArgumentException('Unsupported account two-factor action.');
        }

        $now = $this->clock->now();
        $active = $this->challenges->findActiveForUser($user, $purpose, $now);
        if ([] !== $active) {
            $wait = $this->resendWaitSeconds($active[0], $now);
            if ($wait > 0) {
                throw new TwoFactorThrottleException($wait);
            }
        }

        return $this->createAndSendChallenge($user, $purpose, $now);
    }

    public function verifyChallenge(
        AppUser $user,
        string $purpose,
        string $code,
        ?string $challengeId = null,
    ): bool {
        if (!in_array($purpose, TwoFactorChallenge::PURPOSES, true) || 1 !== preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $expectedId = null;
        if (null !== $challengeId) {
            if (!Uuid::isValid($challengeId)) {
                return false;
            }
            $expectedId = Uuid::fromString($challengeId)->toRfc4122();
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $purpose, $code, $expectedId): bool {
            $now = $this->clock->now();
            $active = $this->challenges->findActiveForUser($user, $purpose, $now, true);
            $target = null;
            foreach ($active as $challenge) {
                if (null === $expectedId || $challenge->getId()->toRfc4122() === $expectedId) {
                    $target = $challenge;
                    break;
                }
            }

            if (!$target instanceof TwoFactorChallenge) {
                return false;
            }

            if ($target->hasReachedMaxAttempts()) {
                $this->consumeAll($active, $now);

                return false;
            }

            $hasher = $this->passwordHashers->getPasswordHasher($user);
            if (!$hasher->verify($target->getCodeHash(), $code)) {
                $target->recordFailedAttempt();
                if ($target->hasReachedMaxAttempts()) {
                    $this->consumeAll($active, $now);
                }

                return false;
            }

            // A successful code invalidates every outstanding code for this user.
            $this->consumeAll($this->challenges->findActiveForUser($user, null, $now), $now);

            return true;
        });
    }

    public function secondsUntilExpiry(TwoFactorChallenge $challenge): int
    {
        return max(0, $challenge->getExpiresAt()->getTimestamp() - $this->clock->now()->getTimestamp());
    }

    private function createAndSendChallenge(
        AppUser $user,
        string $purpose,
        ?\DateTimeImmutable $now = null,
    ): TwoFactorChallenge {
        $now ??= $this->clock->now();
        $this->consumeAll($this->challenges->findActiveForUser($user, $purpose, $now), $now);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hasher = $this->passwordHashers->getPasswordHasher($user);
        $challenge = new TwoFactorChallenge(
            $user,
            $purpose,
            $hasher->hash($code),
            $now->modify('+'.self::CODE_TTL_SECONDS.' seconds'),
            self::MAX_ATTEMPTS,
            $now,
        );

        $this->entityManager->persist($challenge);
        $this->entityManager->flush();

        try {
            $this->sendCode($user, $purpose, $code);
        } catch (\Throwable $exception) {
            $challenge->markConsumed($this->clock->now());
            $this->entityManager->flush();
            $this->logger->error('Two-factor verification email could not be sent.', [
                'userId' => (string) $user->getId(),
                'purpose' => $purpose,
                'exception' => $exception,
            ]);

            throw new TwoFactorDeliveryException('Unable to send verification code.', 0, $exception);
        }

        return $challenge;
    }

    private function sendCode(AppUser $user, string $purpose, string $code): void
    {
        $content = match ($purpose) {
            TwoFactorChallenge::PURPOSE_ENABLE => [
                'subject' => 'Your two-factor authentication setup code',
                'title' => 'Turn on two-factor authentication',
                'intro' => 'Use this code to enable email two-factor authentication for your account.',
            ],
            TwoFactorChallenge::PURPOSE_DISABLE => [
                'subject' => 'Your two-factor authentication change code',
                'title' => 'Turn off two-factor authentication',
                'intro' => 'Use this code to disable email two-factor authentication for your account.',
            ],
            default => [
                'subject' => 'Your Bank & Loan sign-in code',
                'title' => 'Your sign-in verification code',
                'intro' => 'Use this code to finish signing in to Bank & Loan Management.',
            ],
        };

        $variables = [
            'title' => $content['title'],
            'intro' => $content['intro'],
            'code' => $code,
            'expiresInMinutes' => intdiv(self::CODE_TTL_SECONDS, 60),
            'recipientName' => '' !== $user->getFirstName() ? $user->getFirstName() : $user->getFullName(),
        ];

        $email = (new Email())
            ->from($this->fromAddress)
            ->to($user->getEmail())
            ->subject($content['subject'])
            ->text($this->twig->render('email/two_factor_code.txt.twig', $variables))
            ->html($this->twig->render('email/two_factor_code.html.twig', $variables));

        $expiresInMinutes = intdiv(self::CODE_TTL_SECONDS, 60);

        try {
            $this->mailer->send($email);
        } catch (\Throwable $exception) {
            if ($this->codeFiles->isEnabled()
                && null !== $this->codeFiles->write(
                    $user->getEmail(),
                    $content['subject'],
                    $code,
                    false,
                    $expiresInMinutes,
                )
            ) {
                $this->logger->warning('Two-factor verification email delivery failed; code captured to a local file.', [
                    'userId' => (string) $user->getId(),
                    'purpose' => $purpose,
                    'exception' => $exception,
                ]);

                return;
            }

            throw $exception;
        }

        $this->codeFiles->write(
            $user->getEmail(),
            $content['subject'],
            $code,
            $this->codeFiles->usesSmtp(),
            $expiresInMinutes,
        );
    }

    private function findActiveChallenge(
        AppUser $user,
        string $purpose,
        string $challengeId,
        \DateTimeImmutable $now,
    ): ?TwoFactorChallenge {
        if (!Uuid::isValid($challengeId)) {
            return null;
        }

        $expectedId = Uuid::fromString($challengeId)->toRfc4122();
        foreach ($this->challenges->findActiveForUser($user, $purpose, $now) as $challenge) {
            if ($challenge->getId()->toRfc4122() === $expectedId) {
                return $challenge;
            }
        }

        return null;
    }

    private function resendWaitSeconds(TwoFactorChallenge $challenge, \DateTimeImmutable $now): int
    {
        $age = max(0, $now->getTimestamp() - $challenge->getCreatedAt()->getTimestamp());

        return max(0, self::RESEND_COOLDOWN_SECONDS - $age);
    }

    /**
     * @param list<TwoFactorChallenge> $challenges
     */
    private function consumeAll(array $challenges, \DateTimeImmutable $now): void
    {
        foreach ($challenges as $challenge) {
            if (!$challenge->isConsumed()) {
                $challenge->markConsumed($now);
            }
        }
    }
}
