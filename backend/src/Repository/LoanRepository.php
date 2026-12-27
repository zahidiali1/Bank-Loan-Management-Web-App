<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Loan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function save(Loan $loan, bool $flush = false): void
    {
        $this->getEntityManager()->persist($loan);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Generates the next human-readable reference for the given year, e.g. LN-2026-00001.
     */
    public function nextReference(\DateTimeImmutable $now): string
    {
        $prefix = 'LN-'.$now->format('Y').'-';
        $last = $this->createQueryBuilder('l')
            ->select('MAX(l.reference)')
            ->where('l.reference LIKE :prefix')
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
     * @return array{items: list<Loan>, total: int}
     */
    public function search(?string $q, ?string $status, ?string $customerId, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('c', 'o', 'a')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('l.loanOffer', 'o')
            ->leftJoin('l.application', 'a')
            ->orderBy('l.disbursedAt', 'DESC')
            ->addOrderBy('l.createdAt', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $term = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(l.reference) LIKE :q OR LOWER(a.reference) LIKE :q OR LOWER(c.firstName) LIKE :q OR LOWER(c.lastName) LIKE :q OR LOWER(c.nationalId) LIKE :q OR LOWER(o.name) LIKE :q')
                ->setParameter('q', $term);
        }
        if ($status !== null && trim($status) !== '') {
            $qb->andWhere('l.status = :status')->setParameter('status', $status);
        }
        if ($customerId !== null && trim($customerId) !== '') {
            $qb->andWhere('l.customer = :customerId')->setParameter('customerId', Uuid::fromString($customerId), 'uuid');
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy')->resetDQLPart('select');
        $total = (int) $countQb->select('COUNT(DISTINCT l.id)')->getQuery()->getSingleScalarResult();

        $items = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return list<Loan>
     */
    public function findOpenWithInstallments(): array
    {
        /** @var list<Loan> $loans */
        $loans = $this->createQueryBuilder('l')
            ->addSelect('i')
            ->leftJoin('l.installments', 'i')
            ->where('l.status != :closed')
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->orderBy('l.id', 'ASC')
            ->addOrderBy('i.sequenceNumber', 'ASC')
            ->getQuery()
            ->getResult();

        return $loans;
    }
}
