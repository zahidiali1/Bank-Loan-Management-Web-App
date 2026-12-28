<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/notifications')]
final class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'api_notifications_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(50, max(1, (int) $request->query->get('limit', 20)));
        $unread = $request->query->get('unread');
        $unreadOnly = $unread === '1' || $unread === 'true';

        $result = $this->notifications->searchForRecipient($user, $unreadOnly, $page, $limit);

        return new JsonResponse([
            'items' => array_map(fn (Notification $n) => $this->serialize($n), $result['items']),
            'unreadCount' => $this->notifications->countUnread($user),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/unread-count', name: 'api_notifications_unread_count', methods: ['GET'])]
    public function unreadCount(): JsonResponse
    {
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return new JsonResponse(['unreadCount' => $this->notifications->countUnread($user)]);
    }

    #[Route('/read-all', name: 'api_notifications_read_all', methods: ['POST'])]
    public function readAll(): JsonResponse
    {
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $updated = $this->notifications->markAllRead($user, new \DateTimeImmutable());

        return new JsonResponse(['updated' => $updated, 'unreadCount' => 0]);
    }

    #[Route('/{id}/read', name: 'api_notifications_read', methods: ['POST'])]
    public function markRead(string $id): JsonResponse
    {
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }
        if (!$this->isCanonicalUuid($id)) {
            return new JsonResponse(['message' => 'Notification not found.'], 404);
        }

        $notification = $this->notifications->find($id);
        if (!$notification instanceof Notification
            || (string) $notification->getRecipient()?->getId() !== (string) $user->getId()) {
            return new JsonResponse(['message' => 'Notification not found.'], 404);
        }

        if (!$notification->isRead()) {
            $notification->markRead();
            $this->em->flush();
        }

        return new JsonResponse([
            'notification' => $this->serialize($notification),
            'unreadCount' => $this->notifications->countUnread($user),
        ]);
    }

    private function currentUser(): AppUser|JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof AppUser) {
            return new JsonResponse(['message' => 'Authentication required.'], 401);
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Notification $notification): array
    {
        return [
            'id' => (string) $notification->getId(),
            'type' => $notification->getType(),
            'title' => $notification->getTitle(),
            'message' => $notification->getMessage(),
            'relatedEntityType' => $notification->getRelatedEntityType(),
            'relatedEntityId' => $notification->getRelatedEntityId()?->toRfc4122(),
            'channel' => $notification->getChannel(),
            'isRead' => $notification->isRead(),
            'readAt' => $notification->getReadAt()?->format(DATE_ATOM),
            'emailSentAt' => $notification->getEmailSentAt()?->format(DATE_ATOM),
            'createdAt' => $notification->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    private function isCanonicalUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
