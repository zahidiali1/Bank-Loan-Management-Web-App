<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/users')]
#[IsGranted(AppUser::ROLE_ADMIN)]
final class AdminUserController extends AbstractController
{
    public function __construct(
        private readonly AppUserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    #[Route('', name: 'api_admin_users_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $errors = [];

        $q = $this->stringQuery($request, 'q');
        $role = $this->stringQuery($request, 'role');
        if ($role !== null && !in_array($role, AppUser::ROLES, true)) {
            $errors['role'][] = 'Invalid role filter.';
        }
        $status = $this->stringQuery($request, 'status');
        if ($status !== null && !in_array($status, ['active', 'inactive'], true)) {
            $errors['status'][] = 'Status filter must be active or inactive.';
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $result = $this->users->searchForAdmin($q, $role, $status, $page, $limit);

        return new JsonResponse([
            'items' => array_map(fn (AppUser $user) => $this->serialize($user), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_admin_users_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $user = $this->findOr404($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return new JsonResponse(['user' => $this->serialize($user)]);
    }

    #[Route('', name: 'api_admin_users_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $payload = $this->payload($request);
        $user = new AppUser();
        $actor = $this->currentAppUser();
        $errors = $this->apply($user, $payload, true, $actor);

        $password = $this->validatePassword($payload['password'] ?? null, true, $errors);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $user->setPasswordHash($this->passwordHasher->hashPassword($user, (string) $password));
        $this->em->persist($user);
        $this->em->flush();

        return new JsonResponse(['user' => $this->serialize($user)], 201);
    }

    #[Route('/{id}', name: 'api_admin_users_update', methods: ['PUT', 'PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $user = $this->findOr404($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $payload = $this->payload($request);
        $errors = $this->apply($user, $payload, false, $this->currentAppUser());

        $newPassword = null;
        if (array_key_exists('password', $payload)) {
            $newPassword = $this->validatePassword($payload['password'], false, $errors);
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        if ($newPassword !== null) {
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $newPassword));
        }
        $this->em->flush();

        return new JsonResponse(['user' => $this->serialize($user)]);
    }

    #[Route('/{id}/activate', name: 'api_admin_users_activate', methods: ['POST'])]
    public function activate(string $id): JsonResponse
    {
        $user = $this->findOr404($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        if (!$user->isActive()) {
            $user->setIsActive(true);
            $this->em->flush();
        }

        return new JsonResponse(['user' => $this->serialize($user)]);
    }

    #[Route('/{id}/deactivate', name: 'api_admin_users_deactivate', methods: ['POST'])]
    public function deactivate(string $id): JsonResponse
    {
        $user = $this->findOr404($id);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $actor = $this->currentAppUser();
        if ($actor !== null && (string) $user->getId() === (string) $actor->getId()) {
            return $this->validationError(['isActive' => ['You cannot deactivate your own account.']]);
        }

        if ($user->isActive() && $user->getRole() === AppUser::ROLE_ADMIN && 0 === $this->users->countActiveAdmins($user)) {
            return $this->validationError(['isActive' => ['At least one active admin account is required.']]);
        }

        if ($user->isActive()) {
            $user->setIsActive(false);
            $this->em->flush();
        }

        return new JsonResponse(['user' => $this->serialize($user)]);
    }

    private function findOr404(string $id): AppUser|JsonResponse
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            return $this->error('User not found.', 404);
        }
        $user = $this->users->find($id);
        if (!$user instanceof AppUser) {
            return $this->error('User not found.', 404);
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, list<string>>
     */
    private function apply(AppUser $user, array $p, bool $isCreate, ?AppUser $actor): array
    {
        $errors = [];
        $has = static fn (string $key): bool => array_key_exists($key, $p);

        if ($isCreate || $has('email')) {
            $raw = $p['email'] ?? null;
            $email = is_string($raw) ? mb_strtolower(trim($raw)) : '';
            if ($email === '') {
                $errors['email'][] = 'Email is required.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'][] = 'Email is invalid.';
            } elseif (mb_strlen($email) > 180) {
                $errors['email'][] = 'Email must be at most 180 characters.';
            } else {
                $existing = $this->users->findOneByEmail($email);
                if ($existing instanceof AppUser && (string) $existing->getId() !== (string) $user->getId()) {
                    $errors['email'][] = 'This email is already used.';
                } else {
                    $user->setEmail($email);
                }
            }
        }

        if ($isCreate || $has('firstName')) {
            $raw = $p['firstName'] ?? null;
            $firstName = is_string($raw) ? trim($raw) : '';
            if ($firstName === '') {
                $errors['firstName'][] = 'First name is required.';
            } elseif (mb_strlen($firstName) > 100) {
                $errors['firstName'][] = 'First name must be at most 100 characters.';
            } else {
                $user->setFirstName($firstName);
            }
        }

        if ($isCreate || $has('lastName')) {
            $raw = $p['lastName'] ?? null;
            $lastName = is_string($raw) ? trim($raw) : '';
            if ($lastName === '') {
                $errors['lastName'][] = 'Last name is required.';
            } elseif (mb_strlen($lastName) > 100) {
                $errors['lastName'][] = 'Last name must be at most 100 characters.';
            } else {
                $user->setLastName($lastName);
            }
        }

        if ($isCreate || $has('role')) {
            $raw = $p['role'] ?? null;
            $role = is_string($raw) ? $raw : '';
            if ($role === '') {
                $errors['role'][] = 'Role is required.';
            } elseif (!in_array($role, AppUser::ROLES, true)) {
                $errors['role'][] = 'Invalid role.';
            } elseif (!$isCreate && $actor !== null && (string) $actor->getId() === (string) $user->getId() && $role !== $user->getRole()) {
                $errors['role'][] = 'You cannot change your own role.';
            } elseif (!$isCreate
                && $user->isActive()
                && $user->getRole() === AppUser::ROLE_ADMIN
                && $role !== AppUser::ROLE_ADMIN
                && 0 === $this->users->countActiveAdmins($user)
            ) {
                $errors['role'][] = 'At least one active admin account is required.';
            } else {
                $user->setRole($role);
            }
        }

        if ($has('phone')) {
            $raw = $p['phone'];
            if ($raw !== null && !is_string($raw)) {
                $errors['phone'][] = 'Phone must be at most 40 characters.';
            } else {
                $phone = $raw !== null ? trim($raw) : '';
                if (mb_strlen($phone) > 40) {
                    $errors['phone'][] = 'Phone must be at most 40 characters.';
                } else {
                    $user->setPhone($phone === '' ? null : $phone);
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validatePassword(mixed $raw, bool $required, array &$errors): ?string
    {
        if ($raw === null || $raw === '') {
            if ($required) {
                $errors['password'][] = 'Password is required.';
            }

            return null;
        }
        $password = is_string($raw) ? $raw : '';
        if (strlen($password) < 8) {
            $errors['password'][] = 'Password must be at least 8 characters.';

            return null;
        }

        return $password;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AppUser $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'fullName' => $user->getFullName(),
            'phone' => $user->getPhone(),
            'role' => $user->getRole(),
            'isActive' => $user->isActive(),
            'twoFactorEnabled' => $user->isTwoFactorEnabled(),
            'lastLoginAt' => $user->getLastLoginAt()?->format(DATE_ATOM),
            'createdAt' => $user->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $user->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    private function currentAppUser(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    private function stringQuery(Request $request, string $key): ?string
    {
        $value = $request->query->get($key);
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $content = $request->getContent();
        if (trim($content) === '') {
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
     * @param array<string, list<string>> $errors
     */
    private function validationError(array $errors): JsonResponse
    {
        return new JsonResponse([
            'message' => 'Validation failed.',
            'errors' => $errors !== [] ? $errors : new \stdClass(),
        ], 422);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message, 'errors' => new \stdClass()], $status);
    }
}
