<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Installment;
use App\Entity\Loan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Installment>
 */
class InstallmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Installment::class);
    }

    public function save(Installment $installment, bool $flush = false): void
    {
        $this->getEntityManager()->persist($installment);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Unpaid installments past their due date (optionally limited for activity feeds).
     *
     * @return list<Installment>
     */
    public function findUnpaidDueBefore(\DateTimeImmutable $today, ?int $limit = null): array
    {
        $qb = $this->createQueryBuilder('i')
            ->addSelect('l', 'c')
            ->join('i.loan', 'l')
            ->leftJoin('l.customer', 'c')
            ->where('i.dueDate < :today')
            ->andWhere('i.status != :paid')
            ->andWhere('l.status != :closed')
            ->setParameter('today', $today->format('Y-m-d'))
            ->setParameter('paid', Installment::STATUS_PAID)
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->orderBy('i.dueDate', 'DESC')
            ->addOrderBy('i.sequenceNumber', 'DESC');

        if ($limit !== null) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Unpaid installments whose due date falls inside [start, end).
     *
     * @return list<Installment>
     */
    public function findUnpaidDueBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('i')
            ->addSelect('l')
            ->join('i.loan', 'l')
            ->where('i.dueDate >= :start AND i.dueDate < :end')
            ->andWhere('i.status != :paid')
            ->andWhere('l.status != :closed')
            ->setParameter('start', $start->format('Y-m-d'))
            ->setParameter('end', $end->format('Y-m-d'))
            ->setParameter('paid', Installment::STATUS_PAID)
            ->setParameter('closed', Loan::STATUS_CLOSED)
            ->orderBy('i.dueDate', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
