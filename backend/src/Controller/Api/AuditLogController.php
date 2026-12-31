<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/audit-logs')]
final class AuditLogController extends AbstractController
{
    public function __construct(
        private readonly AuditLogRepository $auditLogs,
    ) {
    }

    #[Route('', name: 'api_audit_logs_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_LENDING_MANAGER');

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $errors = [];

        $action = $this->stringQuery($request, 'action');
        $entityType = $this->stringQuery($request, 'entityType');
        $actorId = $this->stringQuery($request, 'actorId');
        $q = $this->stringQuery($request, 'q');
        if ($q !== null && mb_strlen($q) > 120) {
            $q = mb_substr($q, 0, 120);
        }
        if ($actorId !== null && !$this->isCanonicalUuid($actorId)) {
            $errors['actorId'][] = 'Actor filter must be a valid UUID.';
        }
        $from = $this->parseDate($this->stringQuery($request, 'from'), 'from', $errors);
        $toDay = $this->parseDate($this->stringQuery($request, 'to'), 'to', $errors);
        if ($errors !== []) {
            return new JsonResponse([
                'message' => 'Validation failed.',
                'errors' => $errors,
            ], 422);
        }
        $toExclusive = $toDay instanceof \DateTimeImmutable ? $toDay->add(new \DateInterval('P1D')) : null;

        $result = $this->auditLogs->search([
            'action' => $action,
            'entityType' => $entityType,
            'actorId' => $actorId,
            'q' => $q,
            'from' => $from,
            'to' => $toExclusive,
        ], $page, $limit);

        return new JsonResponse([
            'items' => array_map(fn (AuditLog $log) => $this->serialize($log), $result['items']),
            'filterOptions' => [
                'actions' => $this->auditLogs->findDistinctActions(),
                'entityTypes' => $this->auditLogs->findDistinctEntityTypes(),
            ],
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AuditLog $log): array
    {
        $actor = $log->getActor();

        return [
            'id' => (string) $log->getId(),
            'action' => $log->getAction(),
            'entityType' => $log->getEntityType(),
            'entityId' => $log->getEntityId(),
            'actor' => $actor === null ? null : [
                'id' => (string) $actor->getId(),
                'firstName' => $actor->getFirstName(),
                'lastName' => $actor->getLastName(),
                'fullName' => $actor->getFullName(),
                'email' => $actor->getEmail(),
                'role' => $actor->getRole(),
            ],
            'oldValues' => $log->getOldValues(),
            'newValues' => $log->getNewValues(),
            'ipAddress' => $log->getIpAddress(),
            'userAgent' => $log->getUserAgent(),
            'createdAt' => $log->getCreatedAt()->format(DATE_ATOM),
        ];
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
     * @param array<string, list<string>> $errors
     */
    private function parseDate(?string $raw, string $field, array &$errors): ?\DateTimeImmutable
    {
        if ($raw === null) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        $problems = \DateTimeImmutable::getLastErrors();
        if (!$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d') !== $raw
            || ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0))) {
            $errors[$field][] = 'Date must use YYYY-MM-DD format.';

            return null;
        }

        return $date;
    }

    private function isCanonicalUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
