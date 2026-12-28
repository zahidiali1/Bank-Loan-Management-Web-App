<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppUser;
use App\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function save(Notification $notification, bool $flush = false): void
    {
        $this->getEntityManager()->persist($notification);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return array{items: list<Notification>, total: int}
     */
    public function searchForRecipient(AppUser $recipient, bool $unreadOnly, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('n')
            ->where('n.recipient = :recipient')
            ->andWhere('n.channel IN (:channels)')
            ->setParameter('recipient', $recipient->getId(), 'uuid')
            ->setParameter('channels', Notification::IN_APP_CHANNELS)
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC');

        if ($unreadOnly) {
            $qb->andWhere('n.isRead = false');
        }

        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy')->resetDQLPart('select');
        $total = (int) $countQb->select('COUNT(n.id)')->getQuery()->getSingleScalarResult();

        $items = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    public function countUnread(AppUser $recipient): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.recipient = :recipient')
            ->andWhere('n.isRead = false')
            ->andWhere('n.channel IN (:channels)')
            ->setParameter('recipient', $recipient->getId(), 'uuid')
            ->setParameter('channels', Notification::IN_APP_CHANNELS)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markAllRead(AppUser $recipient, \DateTimeImmutable $at): int
    {
        return (int) $this->createQueryBuilder('n')
            ->update()
            ->set('n.isRead', ':read')
            ->set('n.readAt', ':at')
            ->where('n.recipient = :recipient')
            ->andWhere('n.isRead = false')
            ->andWhere('n.channel IN (:channels)')
            ->setParameter('read', true)
            ->setParameter('at', $at)
            ->setParameter('recipient', $recipient->getId(), 'uuid')
            ->setParameter('channels', Notification::IN_APP_CHANNELS)
            ->getQuery()
            ->execute();
    }

    public function existsForTypeAndEntity(string $type, string $relatedEntityType, Uuid $relatedEntityId): bool
    {
        $count = $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.type = :type')
            ->andWhere('n.relatedEntityType = :entityType')
            ->andWhere('n.relatedEntityId = :entityId')
            ->setParameter('type', $type)
            ->setParameter('entityType', $relatedEntityType)
            ->setParameter('entityId', $relatedEntityId, 'uuid')
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }
}
