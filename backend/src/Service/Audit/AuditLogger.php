<?php

declare(strict_types=1);

namespace App\Service\Audit;

use App\Entity\AppUser;
use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds and persists append-only audit log rows with request metadata.
 */
final class AuditLogger
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly AuditLogSanitizer $sanitizer,
    ) {
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function record(
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?AppUser $actor = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        bool $flush = true,
    ): AuditLog {
        $request = $this->requestStack->getCurrentRequest();
        $actor ??= $this->currentActor();
        $ipAddress ??= $request?->getClientIp();
        $userAgent ??= $request?->headers->get('User-Agent');

        if ($userAgent !== null) {
            $userAgent = trim($userAgent);
            $userAgent = $userAgent === '' ? null : mb_substr($userAgent, 0, 255);
        }

        $log = new AuditLog(
            $action,
            $entityType,
            $entityId !== null ? mb_substr($entityId, 0, 36) : null,
            $oldValues !== null ? $this->sanitizer->sanitize($oldValues) : null,
            $newValues !== null ? $this->sanitizer->sanitize($newValues) : null,
            $actor,
            $ipAddress !== null ? mb_substr($ipAddress, 0, 45) : null,
            $userAgent,
        );

        $this->em->persist($log);
        if ($flush) {
            $this->em->flush();
        }

        return $log;
    }

    public function logLogin(AppUser $user): AuditLog
    {
        return $this->record(AuditLog::ACTION_LOGIN, 'AppUser', (string) $user->getId(), null, null, $user);
    }

    public function currentActor(): ?AppUser
    {
        $user = $this->security->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
