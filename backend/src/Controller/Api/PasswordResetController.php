<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/auth/password')]
final class PasswordResetController extends AbstractController
{
    public function __construct(
        private readonly AppUserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.login')]
        private readonly RateLimiterFactory $loginLimiter,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
        #[Autowire('%env(MAILER_FROM_ADDRESS)%')]
        private readonly string $mailerFromAddress,
    ) {
    }

    #[Route('/forgot', name: 'api_auth_password_forgot', methods: ['POST'])]
    public function forgot(Request $request): JsonResponse
    {
        $limit = $this->loginLimiter->create(($request->getClientIp() ?? 'anonymous').'_password_forgot')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->error('Too many requests. Please try again later.', 429);
        }

        $payload = $this->jsonPayload($request);
        $email = mb_strtolower(trim((string) ($payload['email'] ?? '')));

        if ('' === $email) {
            return $this->error('Validation failed.', 422, ['email' => ['Email is required.']]);
        }

        $user = $this->users->findOneByEmail($email);
        if (null !== $user && $user->isActive()) {
            $plainToken = bin2hex(random_bytes(32));
            $user->setPasswordResetTokenHash(hash('sha256', $plainToken));
            $user->setPasswordResetRequestedAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            $resetUrl = rtrim($this->frontendUrl, '/').'/reset-password?token='.urlencode($plainToken);

            try {
                $message = (new Email())
                    ->from($this->mailerFromAddress)
                    ->to($user->getEmail())
                    ->subject('Reset your Bank & Loan password')
                    ->text("Use this link to reset your password (valid for 1 hour):\n\n".$resetUrl);
                $this->mailer->send($message);
            } catch (\Throwable $exception) {
                // Do not leak account existence or mail transport details.
                $this->logger->warning('Password reset email could not be sent.', [
                    'email' => $email,
                    'exception' => $exception,
                ]);
            }
        }

        return new JsonResponse([
            'message' => 'If an active account matches this email, a password reset link has been sent.',
        ]);
    }

    #[Route('/reset', name: 'api_auth_password_reset', methods: ['POST'])]
    public function reset(Request $request): JsonResponse
    {
        $payload = $this->jsonPayload($request);
        $token = (string) ($payload['token'] ?? '');
        $password = (string) ($payload['password'] ?? '');

        $errors = [];
        if ('' === $token) {
            $errors['token'][] = 'Reset token is required.';
        }
        if (strlen($password) < 8) {
            $errors['password'][] = 'Password must be at least 8 characters.';
        }
        if ([] !== $errors) {
            return $this->error('Validation failed.', 422, $errors);
        }

        $user = $this->users->findOneByValidPasswordResetToken($token, new \DateInterval('PT1H'));
        if (null === $user || !$user->isActive()) {
            return $this->error('Invalid or expired reset token.', 400);
        }

        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->setPasswordResetTokenHash(null);
        $user->setPasswordResetRequestedAt(null);
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Password updated. You can now sign in.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonPayload(Request $request): array
    {
        $content = $request->getContent();
        if ('' === trim($content)) {
            return [];
        }

        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string[]> $errors
     */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return new JsonResponse([
            'message' => $message,
            'errors' => [] !== $errors ? $errors : new \stdClass(),
        ], $status);
    }
}
