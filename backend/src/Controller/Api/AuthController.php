<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use App\Repository\AppUserRepository;
use App\Security\TwoFactor\TwoFactorTokenService;
use App\Service\Account\UserSerializer;
use App\Service\Audit\AuditLogger;
use App\Service\TwoFactor\Exception\InvalidTwoFactorChallengeException;
use App\Service\TwoFactor\Exception\TwoFactorDeliveryException;
use App\Service\TwoFactor\Exception\TwoFactorThrottleException;
use App\Service\TwoFactor\TwoFactorService;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/auth')]
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly AppUserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly TwoFactorService $twoFactors,
        private readonly TwoFactorTokenService $twoFactorTokens,
        private readonly UserSerializer $userSerializer,
        private readonly AuditLogger $auditLogger,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'limiter.login')]
        private readonly RateLimiterFactory $loginLimiter,
        #[Autowire(service: 'limiter.two_factor')]
        private readonly RateLimiterFactory $twoFactorLimiter,
        #[Autowire(service: 'limiter.two_factor_email')]
        private readonly RateLimiterFactory $twoFactorEmailLimiter,
    ) {
    }

    #[Route('/login', name: 'api_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $limit = $this->loginLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->error('Too many login attempts. Please try again later.', 429);
        }

        $payload = $this->jsonPayload($request);
        $email = mb_strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        $errors = [];
        if ('' === $email) {
            $errors['email'][] = 'Email is required.';
        }
        if ('' === $password) {
            $errors['password'][] = 'Password is required.';
        }
        if ([] !== $errors) {
            return $this->error('Validation failed.', 422, $errors);
        }

        $user = $this->users->findOneByEmail($email);
        if (!$user instanceof AppUser || !$user->isActive() || !$this->passwordHasher->isPasswordValid($user, $password)) {
            return $this->error('Invalid credentials.', 401);
        }

        if ($user->isTwoFactorEnabled()) {
            try {
                $challenge = $this->twoFactors->requestLoginChallenge($user);
            } catch (TwoFactorDeliveryException) {
                return $this->error('We could not send your verification code. Please try again later.', 503);
            }

            return $this->twoFactorResponse($user, $challenge, $this->twoFactorTokens->createPendingToken($user, $challenge));
        }

        $this->completeLogin($user);

        return new JsonResponse([
            'token' => $this->jwtManager->create($user),
            'twoFactorRequired' => false,
            'user' => $this->userSerializer->serialize($user),
        ]);
    }

    #[Route('/2fa/verify', name: 'api_auth_2fa_verify', methods: ['POST'])]
    public function verifyTwoFactor(Request $request): JsonResponse
    {
        $limit = $this->twoFactorLimiter->create(($request->getClientIp() ?? 'anonymous').'_verify')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->error('Too many two-factor attempts. Please try again later.', 429);
        }

        $payload = $this->jsonPayload($request);
        $token = (string) ($payload['token'] ?? '');
        $code = trim((string) ($payload['code'] ?? ''));

        if ('' === $token || '' === $code) {
            return $this->error('Validation failed.', 422, array_filter([
                'token' => '' === $token ? ['Two-factor token is required.'] : null,
                'code' => '' === $code ? ['Code is required.'] : null,
            ]));
        }

        try {
            $decoded = $this->twoFactorTokens->decodePendingToken($token);
        } catch (\InvalidArgumentException) {
            return $this->error('Invalid or expired two-factor token.', 401);
        }

        $user = $this->users->findOneByEmail($decoded['email']);
        if (!$user instanceof AppUser
            || !$user->isActive()
            || !$user->isTwoFactorEnabled()
            || $user->getId()->toRfc4122() !== $decoded['sub']
        ) {
            return $this->error('Invalid or expired two-factor token.', 401);
        }

        if (!$this->twoFactors->verifyChallenge($user, TwoFactorChallenge::PURPOSE_LOGIN, $code, $decoded['cid'])) {
            return $this->error('Invalid or expired verification code.', 401);
        }

        $this->completeLogin($user);

        return new JsonResponse([
            'token' => $this->jwtManager->create($user),
            'twoFactorRequired' => false,
            'user' => $this->userSerializer->serialize($user),
        ]);
    }

    #[Route('/2fa/resend', name: 'api_auth_2fa_resend', methods: ['POST'])]
    public function resendTwoFactor(Request $request): JsonResponse
    {
        $limit = $this->twoFactorEmailLimiter->create(($request->getClientIp() ?? 'anonymous').'_2fa_resend')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->error('Too many requests. Please try again later.', 429);
        }

        $payload = $this->jsonPayload($request);
        $token = (string) ($payload['token'] ?? '');

        try {
            $decoded = $this->twoFactorTokens->decodePendingToken($token);
        } catch (\InvalidArgumentException) {
            return $this->error('Invalid or expired two-factor token.', 401);
        }

        $user = $this->users->findOneByEmail($decoded['email']);
        if (!$user instanceof AppUser
            || !$user->isActive()
            || !$user->isTwoFactorEnabled()
            || $user->getId()->toRfc4122() !== $decoded['sub']
        ) {
            return $this->error('Invalid or expired two-factor token.', 401);
        }

        try {
            $challenge = $this->twoFactors->resendLoginChallenge($user, $decoded['cid']);
        } catch (InvalidTwoFactorChallengeException) {
            return $this->error('Invalid or expired two-factor token.', 401);
        } catch (TwoFactorThrottleException $exception) {
            return new JsonResponse([
                'message' => 'Please wait before requesting another code.',
                'errors' => new \stdClass(),
                'retryAfterSeconds' => $exception->retryAfterSeconds,
            ], 429);
        } catch (TwoFactorDeliveryException) {
            return $this->error('We could not send your verification code. Please try again later.', 503);
        }

        return $this->twoFactorResponse($user, $challenge, $this->twoFactorTokens->createPendingToken($user, $challenge));
    }

    #[Route('/me', name: 'api_auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->currentAppUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        return new JsonResponse(['user' => $this->userSerializer->serialize($user)]);
    }

    #[Route('/logout', name: 'api_auth_logout', methods: ['POST'])]
    public function logout(): JsonResponse
    {
        // Stateless JWT: client discards the token.
        return new JsonResponse(['message' => 'Logged out.']);
    }

    private function completeLogin(AppUser $user): void
    {
        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->auditLogger->logLogin($user);
    }

    private function twoFactorResponse(AppUser $user, TwoFactorChallenge $challenge, string $pendingToken): JsonResponse
    {
        return new JsonResponse([
            'twoFactorRequired' => true,
            'twoFactorToken' => $pendingToken,
            'expiresInSeconds' => $this->twoFactors->secondsUntilExpiry($challenge),
            'resendAfterSeconds' => TwoFactorService::RESEND_COOLDOWN_SECONDS,
            'maskedEmail' => $this->maskEmail($user->getEmail()),
            'message' => 'Two-factor authentication code required.',
        ]);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (2 !== count($parts)) {
            return '***';
        }

        $local = $parts[0];
        $first = mb_substr($local, 0, 1);
        $masked = $first.str_repeat('*', max(2, mb_strlen($local) - 1));

        return $masked.'@'.$parts[1];
    }

    private function currentAppUser(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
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
