<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * @param array{action?: ?string, entityType?: ?string, actorId?: ?string, q?: ?string, from?: ?\DateTimeImmutable, to?: ?\DateTimeImmutable} $filters
     *
     * @return array{items: list<AuditLog>, total: int}
     */
    public function search(array $filters, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('a')
            ->leftJoin('a.actor', 'actor')
            ->addSelect('actor')
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC');

        if (($filters['action'] ?? null) !== null && $filters['action'] !== '') {
            $qb->andWhere('a.action = :action')->setParameter('action', $filters['action']);
        }
        if (($filters['entityType'] ?? null) !== null && $filters['entityType'] !== '') {
            $qb->andWhere('a.entityType = :entityType')->setParameter('entityType', $filters['entityType']);
        }
        if (($filters['actorId'] ?? null) !== null && $filters['actorId'] !== '') {
            $qb->andWhere('actor.id = :actorId')->setParameter('actorId', Uuid::fromString($filters['actorId']), 'uuid');
        }
        if (($filters['q'] ?? null) !== null && trim($filters['q']) !== '') {
            $term = '%'.mb_strtolower(trim($filters['q'])).'%';
            $qb->andWhere(
                'LOWER(actor.firstName) LIKE :q OR LOWER(actor.lastName) LIKE :q OR LOWER(actor.email) LIKE :q'
                .' OR LOWER(a.action) LIKE :q OR LOWER(a.entityType) LIKE :q OR LOWER(a.entityId) LIKE :q OR LOWER(a.ipAddress) LIKE :q',
            )->setParameter('q', $term);
        }
        if (($filters['from'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('a.createdAt >= :from')->setParameter('from', $filters['from']);
        }
        if (($filters['to'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('a.createdAt < :to')->setParameter('to', $filters['to']);
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy');
        $total = (int) $countQb->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();

        /** @var list<AuditLog> $items */
        $items = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return list<string>
     */
    public function findDistinctActions(): array
    {
        /** @var list<string> $actions */
        $actions = $this->createQueryBuilder('a')
            ->select('DISTINCT a.action')
            ->orderBy('a.action', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map('strval', $actions));
    }

    /**
     * @return list<string>
     */
    public function findDistinctEntityTypes(): array
    {
        /** @var list<string> $types */
        $types = $this->createQueryBuilder('a')
            ->select('DISTINCT a.entityType')
            ->orderBy('a.entityType', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map('strval', $types));
    }
}
