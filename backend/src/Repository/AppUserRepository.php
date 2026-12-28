<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppUser;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<AppUser>
 */
class AppUserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AppUser::class);
    }

    public function save(AppUser $user, bool $flush = false): void
    {
        $this->getEntityManager()->persist($user);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof AppUser) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPasswordHash($newHashedPassword);
        $this->save($user, true);
    }

    public function findOneByEmail(string $email): ?AppUser
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    /**
     * @param list<string> $roles
     * @return list<AppUser>
     */
    public function findActiveByRoles(array $roles, ?AppUser $exclude = null): array
    {
        $qb = $this->createQueryBuilder('u')
            ->where('u.isActive = true')
            ->andWhere('u.role IN (:roles)')
            ->setParameter('roles', $roles)
            ->orderBy('u.email', 'ASC');

        if ($exclude !== null) {
            $qb->andWhere('u.id != :exclude')
                ->setParameter('exclude', $exclude->getId(), 'uuid');
        }

        /** @var list<AppUser> $users */
        $users = $qb->getQuery()->getResult();

        return $users;
    }

    public function findOneByValidPasswordResetToken(string $plainToken, \DateInterval $ttl): ?AppUser
    {
        $hash = hash('sha256', $plainToken);
        $user = $this->findOneBy(['passwordResetTokenHash' => $hash]);

        if (null === $user || null === $user->getPasswordResetRequestedAt()) {
            return null;
        }

        $expiresAt = $user->getPasswordResetRequestedAt()->add($ttl);

        return $expiresAt >= new \DateTimeImmutable() ? $user : null;
    }
}
