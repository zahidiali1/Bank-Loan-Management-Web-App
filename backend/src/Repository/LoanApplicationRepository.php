<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LoanApplication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<LoanApplication>
 */
class LoanApplicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoanApplication::class);
    }

    public function save(LoanApplication $application, bool $flush = false): void
    {
        $this->getEntityManager()->persist($application);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Generates the next human-readable reference for the given year, e.g. LA-2026-00042.
     */
    public function nextReference(\DateTimeImmutable $now): string
    {
        $prefix = 'LA-'.$now->format('Y').'-';
        $last = $this->createQueryBuilder('a')
            ->select('MAX(a.reference)')
            ->where('a.reference LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->getQuery()
            ->getSingleScalarResult();

        $next = 1;
        if (is_string($last) && str_starts_with($last, $prefix)) {
            $next = (int) substr($last, strlen($prefix)) + 1;
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{items: list<LoanApplication>, total: int}
     */
    public function search(
        ?string $q,
        ?string $status,
        ?string $customerId,
        ?string $offerId,
        int $page,
        int $limit,
    ): array {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('c', 'o', 'sb', 'rb', 'db')
            ->leftJoin('a.customer', 'c')
            ->leftJoin('a.loanOffer', 'o')
            ->leftJoin('a.submittedBy', 'sb')
            ->leftJoin('a.reviewedBy', 'rb')
            ->leftJoin('a.decidedBy', 'db')
            ->orderBy('a.createdAt', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $term = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(a.reference) LIKE :q OR LOWER(a.purpose) LIKE :q OR LOWER(c.firstName) LIKE :q OR LOWER(c.lastName) LIKE :q')
                ->setParameter('q', $term);
        }
        if ($status !== null && trim($status) !== '') {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }
        if ($customerId !== null && trim($customerId) !== '') {
            $qb->andWhere('a.customer = :customerId')->setParameter('customerId', Uuid::fromString($customerId), 'uuid');
        }
        if ($offerId !== null && trim($offerId) !== '') {
            $qb->andWhere('a.loanOffer = :offerId')->setParameter('offerId', Uuid::fromString($offerId), 'uuid');
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy')->resetDQLPart('select');
        $total = (int) $countQb->select('COUNT(DISTINCT a.id)')->getQuery()->getSingleScalarResult();

        $items = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return list<LoanApplication>
     */
    public function findRecentlySubmitted(int $limit): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('c', 'sb')
            ->leftJoin('a.customer', 'c')
            ->leftJoin('a.submittedBy', 'sb')
            ->where('a.submittedAt IS NOT NULL')
            ->orderBy('a.submittedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<LoanApplication>
     */
    public function findRecentlyDecided(int $limit): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('c', 'db')
            ->leftJoin('a.customer', 'c')
            ->leftJoin('a.decidedBy', 'db')
            ->where('a.decidedAt IS NOT NULL AND a.decidedBy IS NOT NULL')
            ->orderBy('a.decidedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
