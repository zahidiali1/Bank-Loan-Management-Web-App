<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RepaymentAllocation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RepaymentAllocation>
 */
class RepaymentAllocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RepaymentAllocation::class);
    }
}
