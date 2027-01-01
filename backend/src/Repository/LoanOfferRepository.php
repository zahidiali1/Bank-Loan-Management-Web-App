<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LoanOffer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LoanOffer>
 */
class LoanOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoanOffer::class);
    }

    public function save(LoanOffer $offer, bool $flush = false): void
    {
        $this->getEntityManager()->persist($offer);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return array{items: list<LoanOffer>, total: int}
     */
    public function search(?string $q, ?string $type, ?bool $active, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('o')->orderBy('o.createdAt', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $term = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(o.name) LIKE :q OR LOWER(o.slug) LIKE :q')->setParameter('q', $term);
        }
        if ($type !== null && trim($type) !== '') {
            $qb->andWhere('o.type = :type')->setParameter('type', $type);
        }
        if ($active !== null) {
            $qb->andWhere('o.isActive = :active')->setParameter('active', $active);
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy');
        $total = (int) $countQb->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        $items = $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return list<LoanOffer>
     */
    public function findForExport(?string $q, ?string $type, ?bool $active): array
    {
        $qb = $this->createQueryBuilder('o')
            ->orderBy('o.name', 'ASC')
            ->addOrderBy('o.createdAt', 'ASC');

        if ($q !== null && trim($q) !== '') {
            $term = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(o.name) LIKE :q OR LOWER(o.slug) LIKE :q')->setParameter('q', $term);
        }
        if ($type !== null && trim($type) !== '') {
            $qb->andWhere('o.type = :type')->setParameter('type', $type);
        }
        if ($active !== null) {
            $qb->andWhere('o.isActive = :active')->setParameter('active', $active);
        }

        /** @var list<LoanOffer> $offers */
        $offers = $qb->getQuery()->getResult();

        return $offers;
    }
}
