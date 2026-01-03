<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * Trouve toutes les notifications d'un utilisateur
     *
     * @param User $user
     * @return Notification[]
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les notifications non lues d'un utilisateur
     *
     * @param User $user
     * @return Notification[]
     */
    public function findUnreadByUser(User $user): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.isRead = :isRead')
            ->setParameter('user', $user)
            ->setParameter('isRead', false)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les notifications lues d'un utilisateur
     *
     * @param User $user
     * @return Notification[]
     */
    public function findReadByUser(User $user): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.isRead = :isRead')
            ->setParameter('user', $user)
            ->setParameter('isRead', true)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les notifications non lues d'un utilisateur
     *
     * @param User $user
     * @return int
     */
    public function countUnreadByUser(User $user): int
    {
        return $this->count([
            'user' => $user,
            'isRead' => false,
        ]);
    }

    /**
     * Trouve les notifications récentes d'un utilisateur
     *
     * @param User $user
     * @param int $limit
     * @return Notification[]
     */
    public function findRecentByUser(User $user, int $limit = 10): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les notifications liées à un ticket
     *
     * @param Ticket $ticket
     * @return Notification[]
     */
    public function findByTicket(Ticket $ticket): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.relatedTicket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les notifications par type
     *
     * @param string $type
     * @return Notification[]
     */
    public function findByType(string $type): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.type = :type')
            ->setParameter('type', $type)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Marque toutes les notifications d'un utilisateur comme lues
     *
     * @param User $user
     * @return int Nombre de notifications mises à jour
     */
    public function markAllAsReadForUser(User $user): int
    {
        return $this->createQueryBuilder('n')
            ->update()
            ->set('n.isRead', ':isRead')
            ->set('n.readAt', ':readAt')
            ->where('n.user = :user')
            ->andWhere('n.isRead = :currentIsRead')
            ->setParameter('isRead', true)
            ->setParameter('readAt', new \DateTime())
            ->setParameter('user', $user)
            ->setParameter('currentIsRead', false)
            ->getQuery()
            ->execute();
    }

    /**
     * Supprime les anciennes notifications lues
     *
     * @param int $daysOld Nombre de jours
     * @return int Nombre de notifications supprimées
     */
    public function deleteOldReadNotifications(int $daysOld = 30): int
    {
        $date = new \DateTime("-{$daysOld} days");

        return $this->createQueryBuilder('n')
            ->delete()
            ->where('n.createdAt < :date')
            ->andWhere('n.isRead = :isRead')
            ->setParameter('date', $date)
            ->setParameter('isRead', true)
            ->getQuery()
            ->execute();
    }

    /**
     * Trouve les notifications créées aujourd'hui
     *
     * @return Notification[]
     */
    public function findCreatedToday(): array
    {
        $today = new \DateTime('today');

        return $this->createQueryBuilder('n')
            ->where('n.createdAt >= :today')
            ->setParameter('today', $today)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des notifications par type
     *
     * @return array
     */
    public function getStatisticsByType(): array
    {
        return $this->createQueryBuilder('n')
            ->select(
                'n.type',
                'COUNT(n.id) as count'
            )
            ->groupBy('n.type')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les utilisateurs avec le plus de notifications non lues
     *
     * @param int $limit
     * @return array
     */
    public function findUsersWithMostUnread(int $limit = 10): array
    {
        return $this->createQueryBuilder('n')
            ->select(
                'u.id',
                'u.firstName',
                'u.lastName',
                'COUNT(n.id) as unreadCount'
            )
            ->join('n.user', 'u')
            ->where('n.isRead = :isRead')
            ->setParameter('isRead', false)
            ->groupBy('u.id')
            ->orderBy('unreadCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte le nombre total de notifications par utilisateur
     *
     * @param User $user
     * @return int
     */
    public function countByUser(User $user): int
    {
        return $this->count(['user' => $user]);
    }

    /**
     * Trouve les notifications d'une période donnée
     *
     * @param \DateTimeInterface $startDate
     * @param \DateTimeInterface $endDate
     * @return Notification[]
     */
    public function findBetweenDates(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.createdAt >= :startDate')
            ->andWhere('n.createdAt <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche dans les notifications
     *
     * @param User $user
     * @param string $query
     * @return Notification[]
     */
    public function searchForUser(User $user, string $query): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.title LIKE :query OR n.message LIKE :query')
            ->setParameter('user', $user)
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les notifications non lues par type pour un utilisateur
     *
     * @param User $user
     * @return array
     */
    public function countUnreadByTypeForUser(User $user): array
    {
        return $this->createQueryBuilder('n')
            ->select(
                'n.type',
                'COUNT(n.id) as count'
            )
            ->where('n.user = :user')
            ->andWhere('n.isRead = :isRead')
            ->setParameter('user', $user)
            ->setParameter('isRead', false)
            ->groupBy('n.type')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }
}