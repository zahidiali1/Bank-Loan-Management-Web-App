<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\ApplicationComment;
use App\Entity\AppUser;
use App\Entity\AuditLog;
use App\Entity\Collateral;
use App\Entity\Customer;
use App\Entity\Loan;
use App\Entity\LoanApplication;
use App\Entity\LoanOffer;
use App\Entity\Repayment;
use App\Service\Audit\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnClearEventArgs;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\Uid\Uuid;

/**
 * Converts Doctrine unit-of-work changes on business entities into immutable audit rows.
 */
final class AuditLogSubscriber
{
    /**
     * Top-level business records are audited. Installments, repayment allocations, notifications and
     * the audit log itself are internals that would only add noise to the trail.
     *
     * @var list<class-string>
     */
    private const AUDITED_ENTITIES = [
        AppUser::class,
        ApplicationComment::class,
        Collateral::class,
        Customer::class,
        Loan::class,
        LoanApplication::class,
        LoanOffer::class,
        Repayment::class,
    ];

    /**
     * @var list<array{
     *     action: string,
     *     entityType: string,
     *     entityId: ?string,
     *     oldValues: ?array<string, mixed>,
     *     newValues: ?array<string, mixed>,
     *     actor: ?AppUser
     * }>
     */
    private array $pending = [];
    private bool $recording = false;

    public function __construct(
        private readonly AuditLogger $logger,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->recording) {
            return;
        }

        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $actor = $this->logger->currentActor();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $className = $this->auditedClass($em, $entity);
            if ($className === null) {
                continue;
            }
            $meta = $em->getClassMetadata($className);
            $action = match (true) {
                $entity instanceof Loan => AuditLog::ACTION_DISBURSE,
                $entity instanceof Repayment => AuditLog::ACTION_REPAYMENT,
                default => AuditLog::ACTION_CREATE,
            };
            $this->queue($em, $action, $className, $entity, null, $this->snapshot($em, $meta, $entity), $actor);
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $className = $this->auditedClass($em, $entity);
            if ($className === null) {
                continue;
            }
            $meta = $em->getClassMetadata($className);
            $old = [];
            $new = [];
            foreach ($uow->getEntityChangeSet($entity) as $field => [$before, $after]) {
                if ($field === 'updatedAt') {
                    continue;
                }
                if ($meta->hasAssociation($field)) {
                    $before = $this->identifierOf($em, $before);
                    $after = $this->identifierOf($em, $after);
                }
                $old[$field] = $before;
                $new[$field] = $after;
            }
            if ($old === []) {
                continue;
            }
            if ($className === AppUser::class && array_keys($old) === ['lastLoginAt']) {
                // Successful sign-ins are recorded explicitly as LOGIN rows.
                continue;
            }
            $action = array_key_exists('status', $old) ? AuditLog::ACTION_STATUS_CHANGE : AuditLog::ACTION_UPDATE;
            $this->queue($em, $action, $className, $entity, $old, $new, $actor);
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $className = $this->auditedClass($em, $entity);
            if ($className === null) {
                continue;
            }
            $meta = $em->getClassMetadata($className);
            $this->queue($em, AuditLog::ACTION_DELETE, $className, $entity, $this->snapshot($em, $meta, $entity), null, $actor);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->pending === [] || $this->recording) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];
        $this->recording = true;

        try {
            foreach ($pending as $entry) {
                $this->logger->record(
                    $entry['action'],
                    $entry['entityType'],
                    $entry['entityId'],
                    $entry['oldValues'],
                    $entry['newValues'],
                    $entry['actor'],
                    null,
                    null,
                    false,
                );
            }
            $args->getObjectManager()->flush();
        } finally {
            $this->recording = false;
        }
    }

    public function onClear(OnClearEventArgs $args): void
    {
        $this->pending = [];
    }

    private function auditedClass(EntityManagerInterface $em, object $entity): ?string
    {
        $className = $em->getClassMetadata($entity::class)->getName();

        return in_array($className, self::AUDITED_ENTITIES, true) ? $className : null;
    }

    /**
     * @param ClassMetadata<object> $meta
     */
    private function queue(
        EntityManagerInterface $em,
        string $action,
        string $className,
        object $entity,
        ?array $oldValues,
        ?array $newValues,
        ?AppUser $actor,
    ): void {
        $this->pending[] = [
            'action' => $action,
            'entityType' => self::shortName($className),
            'entityId' => $this->identifierOf($em, $entity),
            'oldValues' => $oldValues,
            'newValues' => $newValues,
            'actor' => $actor,
        ];
    }

    /**
     * @param ClassMetadata<object> $meta
     *
     * @return array<string, mixed>
     */
    private function snapshot(EntityManagerInterface $em, ClassMetadata $meta, object $entity): array
    {
        $values = [];
        foreach ($meta->getFieldNames() as $field) {
            $values[$field] = $meta->getFieldValue($entity, $field);
        }
        foreach ($meta->getAssociationNames() as $field) {
            if ($meta->isSingleValuedAssociation($field) && !$meta->isAssociationInverseSide($field)) {
                $values[$field] = $this->identifierOf($em, $meta->getFieldValue($entity, $field));
            }
        }

        return $values;
    }

    private function identifierOf(EntityManagerInterface $em, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof Uuid) {
            return $value->toRfc4122();
        }
        if (is_object($value)) {
            $meta = $em->getClassMetadata($value::class);
            $identifiers = $meta->getIdentifierValues($value);
            $identifier = reset($identifiers);
            if ($identifier instanceof Uuid) {
                return $identifier->toRfc4122();
            }
            if (is_scalar($identifier) || $identifier instanceof \Stringable) {
                return (string) $identifier;
            }

            return null;
        }
        if (is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return null;
    }

    private static function shortName(string $className): string
    {
        $position = strrpos($className, '\\');

        return $position === false ? $className : substr($className, $position + 1);
    }
}
