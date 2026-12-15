<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use App\Security\TwoFactor\TwoFactorTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
        private readonly TotpAuthenticatorInterface $totpAuthenticator,
        private readonly TwoFactorTokenService $twoFactorTokens,
        private readonly EntityManagerInterface $entityManager,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'limiter.login')]
        private readonly RateLimiterFactory $loginLimiter,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'limiter.two_factor')]
        private readonly RateLimiterFactory $twoFactorLimiter,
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

        if ($user->isTotpAuthenticationEnabled()) {
            return new JsonResponse([
                'twoFactorRequired' => true,
                'twoFactorToken' => $this->twoFactorTokens->createPendingToken($user),
                'message' => 'Two-factor authentication code required.',
            ]);
        }

        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        return new JsonResponse([
            'token' => $this->jwtManager->create($user),
            'twoFactorRequired' => false,
            'user' => $this->serializeUser($user),
        ]);
    }

    #[Route('/2fa/verify', name: 'api_auth_2fa_verify', methods: ['POST'])]
    public function verifyTwoFactor(Request $request): JsonResponse
    {
        $limit = $this->twoFactorLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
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
        if (!$user instanceof AppUser || !$user->isTotpAuthenticationEnabled()) {
            return $this->error('Invalid or expired two-factor token.', 401);
        }

        if (!$this->totpAuthenticator->checkCode($user, $code)) {
            return $this->error('Invalid two-factor code.', 401);
        }

        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        return new JsonResponse([
            'token' => $this->jwtManager->create($user),
            'twoFactorRequired' => false,
            'user' => $this->serializeUser($user),
        ]);
    }

    #[Route('/2fa/setup', name: 'api_auth_2fa_setup', methods: ['POST'])]
    public function setupTwoFactor(): JsonResponse
    {
        $user = $this->currentAppUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        if (!$user->isTotpAuthenticationEnabled()) {
            $user->setTotpSecret($this->totpAuthenticator->generateSecret());
            $user->setIsTwoFactorEnabled(false);
            $this->entityManager->flush();
        }

        $qrContent = $this->totpAuthenticator->getQRContent($user);

        return new JsonResponse([
            'enabled' => $user->isTotpAuthenticationEnabled(),
            'secret' => $user->getTotpSecret(),
            'provisioningUri' => $qrContent,
            'issuer' => 'Bank & Loan Management',
        ]);
    }

    #[Route('/2fa/enable', name: 'api_auth_2fa_enable', methods: ['POST'])]
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $this->currentAppUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $payload = $this->jsonPayload($request);
        $code = trim((string) ($payload['code'] ?? ''));
        if ('' === $code) {
            return $this->error('Validation failed.', 422, ['code' => ['Code is required.']]);
        }

        if (null === $user->getTotpSecret()) {
            $user->setTotpSecret($this->totpAuthenticator->generateSecret());
        }

        if (!$this->totpAuthenticator->checkCode($user, $code)) {
            return $this->error('Invalid two-factor code.', 422, ['code' => ['Invalid two-factor code.']]);
        }

        $user->setIsTwoFactorEnabled(true);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Two-factor authentication enabled.',
            'enabled' => true,
        ]);
    }

    #[Route('/me', name: 'api_auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->currentAppUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        return new JsonResponse(['user' => $this->serializeUser($user)]);
    }

    #[Route('/logout', name: 'api_auth_logout', methods: ['POST'])]
    public function logout(): JsonResponse
    {
        // Stateless JWT: client discards the token.
        return new JsonResponse(['message' => 'Logged out.']);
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
     * @return array<string, mixed>
     */
    private function serializeUser(AppUser $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'fullName' => $user->getFullName(),
            'role' => $user->getRole(),
            'roles' => $user->getRoles(),
            'twoFactorEnabled' => $user->isTotpAuthenticationEnabled(),
        ];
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
