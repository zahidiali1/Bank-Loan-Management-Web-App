<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Service\Account\UserSerializer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Intl\Languages;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/api/account')]
final class AccountController extends AbstractController
{
    private const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
    private const AVATAR_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserSerializer $serializer,
    ) {
    }

    #[Route('/settings', name: 'api_account_settings_show', methods: ['GET'])]
    public function showSettings(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        return new JsonResponse(['user' => $this->serializer->serialize($user)]);
    }

    #[Route('/settings', name: 'api_account_settings_update', methods: ['PATCH', 'PUT'])]
    public function updateSettings(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $payload = $this->payload($request);
        $errors = [];

        if (array_key_exists('language', $payload)) {
            $raw = $payload['language'];
            $language = is_string($raw) ? trim($raw) : '';
            if ($language === '' || !array_key_exists($language, Languages::getNames('en'))) {
                $errors['language'][] = 'Unsupported language.';
            } else {
                $user->setLanguage($language);
            }
        }

        if (array_key_exists('displayCurrency', $payload)) {
            $raw = $payload['displayCurrency'];
            $currency = is_string($raw) ? strtoupper(trim($raw)) : '';
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $errors['displayCurrency'][] = 'Currency must be a 3-letter code.';
            } else {
                $user->setDisplayCurrency($currency);
            }
        }

        if (array_key_exists('notificationChannel', $payload)) {
            $raw = $payload['notificationChannel'];
            $channel = is_string($raw) ? strtoupper(trim($raw)) : '';
            if (!in_array($channel, AppUser::NOTIFICATION_CHANNELS, true)) {
                $errors['notificationChannel'][] = 'Notification channel must be IN_APP, EMAIL or BOTH.';
            } else {
                $user->setNotificationChannel($channel);
            }
        }

        if ($errors !== []) {
            return $this->error('Validation failed.', 422, $errors);
        }

        $this->em->flush();

        return new JsonResponse([
            'message' => 'Settings updated.',
            'user' => $this->serializer->serialize($user),
        ]);
    }

    #[Route('/avatar', name: 'api_account_avatar_upload', methods: ['POST'])]
    public function uploadAvatar(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $file = $request->files->get('avatar');
        if (!$file instanceof UploadedFile) {
            return $this->error('Validation failed.', 422, ['avatar' => ['Profile picture is required.']]);
        }
        if (!$file->isValid()) {
            return $this->error('Validation failed.', 422, ['avatar' => ['Profile picture upload failed.']]);
        }
        if ($file->getSize() > self::AVATAR_MAX_BYTES) {
            return $this->error('Validation failed.', 422, ['avatar' => ['Profile picture must be 2 MB or smaller.']]);
        }

        $mime = $file->getMimeType();
        $extension = $mime !== null ? (self::AVATAR_MIME_EXTENSIONS[$mime] ?? null) : null;
        if ($extension === null) {
            return $this->error('Validation failed.', 422, ['avatar' => ['Profile picture must be a JPEG, PNG or WebP image.']]);
        }

        $directory = $this->avatarDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return $this->error('Unable to store the profile picture.', 500);
        }

        $filename = Uuid::v7()->toRfc4122().'.'.$extension;
        $file->move($directory, $filename);
        $this->deleteAvatarFile($user->getProfilePicture());

        $user->setProfilePicture('uploads/avatars/'.$filename);
        $this->em->flush();

        return new JsonResponse([
            'message' => 'Profile picture updated.',
            'user' => $this->serializer->serialize($user),
        ]);
    }

    #[Route('/avatar', name: 'api_account_avatar_delete', methods: ['DELETE'])]
    public function deleteAvatar(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $this->deleteAvatarFile($user->getProfilePicture());
        $user->setProfilePicture(null);
        $this->em->flush();

        return new JsonResponse([
            'message' => 'Profile picture removed.',
            'user' => $this->serializer->serialize($user),
        ]);
    }

    private function currentUser(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    private function avatarDirectory(): string
    {
        return $this->getParameter('kernel.project_dir').'/public/uploads/avatars';
    }

    private function deleteAvatarFile(?string $relativePath): void
    {
        if ($relativePath === null || !str_starts_with($relativePath, 'uploads/avatars/')) {
            return;
        }
        $path = $this->getParameter('kernel.project_dir').'/public/'.$relativePath;
        if (is_file($path)) {
            @unlink($path);
        }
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
     * @param array<string, string[]> $errors
     */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return new JsonResponse([
            'message' => $message,
            'errors' => $errors !== [] ? $errors : new \stdClass(),
        ], $status);
    }
}
