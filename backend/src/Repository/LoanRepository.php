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

    public function countOpen(): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.status != :closed')
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Outstanding balances of open loans grouped by currency.
     *
     * @return list<array{currency: string, principal: string, interest: string, fees: string}>
     */
    public function findOpenBalances(): array
    {
        return $this->createQueryBuilder('l')
            ->select(
                'l.currency AS currency',
                'l.outstandingPrincipal AS principal',
                'l.outstandingInterest AS interest',
                'l.outstandingFees AS fees',
            )
            ->where('l.status != :closed')
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @return list<array{disbursedAt: \DateTimeImmutable, principalAmount: string, currency: string}>
     */
    public function findDisbursedBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('l')
            ->select(
                'l.disbursedAt AS disbursedAt',
                'l.principalAmount AS principalAmount',
                'l.currency AS currency',
            )
            ->where('l.disbursedAt >= :start AND l.disbursedAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @return list<array{type: string, total: int|string}>
     */
    public function countOpenByOfferType(): array
    {
        return $this->createQueryBuilder('l')
            ->select('o.type AS type', 'COUNT(l.id) AS total')
            ->join('l.loanOffer', 'o')
            ->where('l.status != :closed')
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->groupBy('o.type')
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @return list<Loan>
     */
    public function findRecentlyDisbursed(int $limit): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'db')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('l.disbursedBy', 'db')
            ->orderBy('l.disbursedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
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

    /**
     * @return list<Loan>
     */
    public function findForReport(?string $status = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('c', 'o', 'a', 'db')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('l.loanOffer', 'o')
            ->leftJoin('l.application', 'a')
            ->leftJoin('l.disbursedBy', 'db')
            ->orderBy('l.disbursedAt', 'DESC')
            ->addOrderBy('l.reference', 'DESC');
        if ($status !== null && '' !== $status) {
            $qb->andWhere('l.status = :status')->setParameter('status', $status);
        }

        /** @var list<Loan> $loans */
        $loans = $qb->getQuery()->getResult();

        return $loans;
    }

    /**
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('l')
            ->select('l.status AS status', 'COUNT(l.id) AS total')
            ->groupBy('l.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }
}
