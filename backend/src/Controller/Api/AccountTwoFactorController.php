<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use App\Service\Account\UserSerializer;
use App\Service\TwoFactor\Exception\TwoFactorDeliveryException;
use App\Service\TwoFactor\Exception\TwoFactorThrottleException;
use App\Service\TwoFactor\TwoFactorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/account/2fa')]
final class AccountTwoFactorController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TwoFactorService $twoFactors,
        private readonly UserSerializer $serializer,
        #[Autowire(service: 'limiter.two_factor_email')]
        private readonly RateLimiterFactory $emailLimiter,
    ) {
    }

    #[Route('/enable/request', name: 'api_account_2fa_enable_request', methods: ['POST'])]
    public function requestEnable(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }
        if ($user->isTwoFactorEnabled()) {
            return $this->error('Email two-factor authentication is already enabled.', 409);
        }

        return $this->sendChallenge($request, $user, TwoFactorChallenge::PURPOSE_ENABLE);
    }

    #[Route('/enable/confirm', name: 'api_account_2fa_enable_confirm', methods: ['POST'])]
    public function confirmEnable(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }
        if ($user->isTwoFactorEnabled()) {
            return $this->error('Email two-factor authentication is already enabled.', 409);
        }

        $code = trim((string) ($this->payload($request)['code'] ?? ''));
        if ('' === $code) {
            return $this->error('Validation failed.', 422, ['code' => ['Code is required.']]);
        }
        if (!$this->twoFactors->verifyChallenge($user, TwoFactorChallenge::PURPOSE_ENABLE, $code)) {
            return $this->error('Invalid or expired verification code.', 422, ['code' => ['Invalid or expired verification code.']]);
        }

        $user->setIsTwoFactorEnabled(true);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Email two-factor authentication enabled.',
            'enabled' => true,
            'user' => $this->serializer->serialize($user),
        ]);
    }

    #[Route('/disable/request', name: 'api_account_2fa_disable_request', methods: ['POST'])]
    public function requestDisable(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }
        if (!$user->isTwoFactorEnabled()) {
            return $this->error('Email two-factor authentication is not enabled.', 409);
        }

        return $this->sendChallenge($request, $user, TwoFactorChallenge::PURPOSE_DISABLE);
    }

    #[Route('/disable/confirm', name: 'api_account_2fa_disable_confirm', methods: ['POST'])]
    public function confirmDisable(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }
        if (!$user->isTwoFactorEnabled()) {
            return $this->error('Email two-factor authentication is not enabled.', 409);
        }

        $code = trim((string) ($this->payload($request)['code'] ?? ''));
        if ('' === $code) {
            return $this->error('Validation failed.', 422, ['code' => ['Code is required.']]);
        }
        if (!$this->twoFactors->verifyChallenge($user, TwoFactorChallenge::PURPOSE_DISABLE, $code)) {
            return $this->error('Invalid or expired verification code.', 422, ['code' => ['Invalid or expired verification code.']]);
        }

        $user->setIsTwoFactorEnabled(false);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Email two-factor authentication disabled.',
            'enabled' => false,
            'user' => $this->serializer->serialize($user),
        ]);
    }

    private function sendChallenge(Request $request, AppUser $user, string $purpose): JsonResponse
    {
        $limit = $this->emailLimiter->create('account_2fa_'.$user->getId()->toRfc4122().'_'.$purpose)->consume(1);
        if (!$limit->isAccepted()) {
            return $this->error('Too many requests. Please try again later.', 429);
        }

        $password = (string) ($this->payload($request)['password'] ?? '');
        if ('' === $password) {
            return $this->error('Validation failed.', 422, ['password' => ['Current password is required.']]);
        }
        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            return $this->error('Validation failed.', 422, ['password' => ['Current password is incorrect.']]);
        }

        try {
            $challenge = $this->twoFactors->requestAccountChallenge($user, $purpose);
        } catch (TwoFactorThrottleException $exception) {
            return new JsonResponse([
                'message' => 'Please wait before requesting another code.',
                'errors' => new \stdClass(),
                'retryAfterSeconds' => $exception->retryAfterSeconds,
            ], 429);
        } catch (TwoFactorDeliveryException) {
            return $this->error('We could not send your verification code. Please try again later.', 503);
        }

        return new JsonResponse([
            'message' => 'Verification code sent.',
            'expiresInSeconds' => $this->twoFactors->secondsUntilExpiry($challenge),
            'resendAfterSeconds' => TwoFactorService::RESEND_COOLDOWN_SECONDS,
        ]);
    }

    private function currentUser(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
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
