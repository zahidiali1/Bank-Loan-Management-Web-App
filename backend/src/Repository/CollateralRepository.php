<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Collateral;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Collateral>
 */
class CollateralRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Collateral::class);
    }

    public function save(Collateral $collateral, bool $flush = false): void
    {
        $this->getEntityManager()->persist($collateral);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
