<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppUser;
use App\Entity\TwoFactorChallenge;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TwoFactorChallenge>
 */
class TwoFactorChallengeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TwoFactorChallenge::class);
    }

    /**
     * @return list<TwoFactorChallenge>
     */
    public function findActiveForUser(
        AppUser $user,
        ?string $purpose = null,
        ?\DateTimeImmutable $now = null,
        bool $lock = false,
    ): array {
        $now ??= new \DateTimeImmutable();

        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->andWhere('c.consumedAt IS NULL')
            ->andWhere('c.expiresAt > :now')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('c.createdAt', 'DESC')
            ->addOrderBy('c.id', 'DESC');

        if (null !== $purpose) {
            $qb->andWhere('c.purpose = :purpose')
                ->setParameter('purpose', $purpose);
        }

        $query = $qb->getQuery();
        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        /** @var list<TwoFactorChallenge> $challenges */
        $challenges = $query->getResult();
        return $challenges;
    }
}
