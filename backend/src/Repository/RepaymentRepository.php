<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Repayment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Repayment>
 */
class RepaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Repayment::class);
    }

    public function save(Repayment $repayment, bool $flush = false): void
    {
        $this->getEntityManager()->persist($repayment);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Generates the next receipt reference for the given year, e.g. RP-2026-00001.
     */
    public function nextReference(\DateTimeImmutable $now): string
    {
        $prefix = 'RP-'.$now->format('Y').'-';
        $last = $this->createQueryBuilder('r')
            ->select('MAX(r.reference)')
            ->where('r.reference LIKE :prefix')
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
     * @return array{items: list<Repayment>, total: int}
     */
    public function search(?string $q, ?string $loanId, ?string $method, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('l', 'c', 'rb')
            ->leftJoin('r.loan', 'l')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('r.recordedBy', 'rb')
            ->orderBy('r.paymentDate', 'DESC')
            ->addOrderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.reference', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $term = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(r.reference) LIKE :q OR LOWER(l.reference) LIKE :q OR LOWER(c.firstName) LIKE :q OR LOWER(c.lastName) LIKE :q OR LOWER(c.nationalId) LIKE :q')
                ->setParameter('q', $term);
        }
        if ($loanId !== null && trim($loanId) !== '') {
            $qb->andWhere('r.loan = :loanId')->setParameter('loanId', Uuid::fromString($loanId), 'uuid');
        }
        if ($method !== null && trim($method) !== '') {
            $qb->andWhere('r.method = :method')->setParameter('method', $method);
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy')->resetDQLPart('select');
        $total = (int) $countQb->select('COUNT(DISTINCT r.id)')->getQuery()->getSingleScalarResult();

        $items = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return list<array{paymentDate: \DateTimeImmutable, amount: string, currency: string}>
     */
    public function findPaidBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('r')
            ->select(
                'r.paymentDate AS paymentDate',
                'r.amount AS amount',
                'l.currency AS currency',
            )
            ->join('r.loan', 'l')
            ->where('r.paymentDate >= :start AND r.paymentDate < :end')
            ->setParameter('start', $start->format('Y-m-d'))
            ->setParameter('end', $end->format('Y-m-d'))
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @return list<Repayment>
     */
    public function findRecentlyRecorded(int $limit): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('l', 'c', 'rb')
            ->join('r.loan', 'l')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('r.recordedBy', 'rb')
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Repayment>
     */
    public function findForReport(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('l', 'c', 'rb')
            ->leftJoin('r.loan', 'l')
            ->leftJoin('l.customer', 'c')
            ->leftJoin('r.recordedBy', 'rb')
            ->orderBy('r.paymentDate', 'DESC')
            ->addOrderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.reference', 'DESC');

        if ($from instanceof \DateTimeImmutable) {
            $qb->andWhere('r.paymentDate >= :from')->setParameter('from', $from->format('Y-m-d'));
        }
        if ($to instanceof \DateTimeImmutable) {
            $qb->andWhere('r.paymentDate <= :to')->setParameter('to', $to->format('Y-m-d'));
        }

        /** @var list<Repayment> $repayments */
        $repayments = $qb->getQuery()->getResult();

        return $repayments;
    }
}
