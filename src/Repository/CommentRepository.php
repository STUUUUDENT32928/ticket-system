<?php

namespace App\Repository;

use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Comment>
 */
class CommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comment::class);
    }

    /**
     * Trouve tous les commentaires d'un ticket
     *
     * @param Ticket $ticket
     * @return Comment[]
     */
    public function findByTicket(Ticket $ticket): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les commentaires récents pour un ticket
     *
     * @param Ticket $ticket
     * @param int $limit
     * @return Comment[]
     */
    public function findRecentByTicket(Ticket $ticket, int $limit = 5): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve tous les commentaires d'un auteur
     *
     * @param User $author
     * @return Comment[]
     */
    public function findByAuthor(User $author): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.author = :author')
            ->setParameter('author', $author)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les commentaires d'un ticket
     *
     * @param Ticket $ticket
     * @return int
     */
    public function countByTicket(Ticket $ticket): int
    {
        return $this->count(['ticket' => $ticket]);
    }

    /**
     * Trouve les commentaires internes (visibles uniquement par les techniciens)
     *
     * @param Ticket $ticket
     * @return Comment[]
     */
    public function findInternalByTicket(Ticket $ticket): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.ticket = :ticket')
            ->andWhere('c.isInternal = :internal')
            ->setParameter('ticket', $ticket)
            ->setParameter('internal', true)
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les commentaires publics (visibles par tous)
     *
     * @param Ticket $ticket
     * @return Comment[]
     */
    public function findPublicByTicket(Ticket $ticket): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.ticket = :ticket')
            ->andWhere('c.isInternal = :internal')
            ->setParameter('ticket', $ticket)
            ->setParameter('internal', false)
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les commentaires récents (tous tickets confondus)
     *
     * @param int $limit
     * @return Comment[]
     */
    public function findRecent(int $limit = 10): array
    {
        return $this->createQueryBuilder('c')
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche dans les commentaires
     *
     * @param string $query
     * @return Comment[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.content LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve le dernier commentaire d'un ticket
     *
     * @param Ticket $ticket
     * @return Comment|null
     */
    public function findLastByTicket(Ticket $ticket): ?Comment
    {
        return $this->createQueryBuilder('c')
            ->where('c.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Compte le nombre total de commentaires par utilisateur
     *
     * @param User $user
     * @return int
     */
    public function countByAuthor(User $user): int
    {
        return $this->count(['author' => $user]);
    }

    /**
     * Trouve les commentaires créés aujourd'hui
     *
     * @return Comment[]
     */
    public function findCreatedToday(): array
    {
        $today = new \DateTime('today');

        return $this->createQueryBuilder('c')
            ->where('c.createdAt >= :today')
            ->setParameter('today', $today)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des commentaires par utilisateur
     *
     * @param int $limit
     * @return array
     */
    public function getTopCommenters(int $limit = 10): array
    {
        return $this->createQueryBuilder('c')
            ->select(
                'u.id',
                'u.firstName',
                'u.lastName',
                'COUNT(c.id) as commentCount'
            )
            ->join('c.author', 'u')
            ->groupBy('u.id')
            ->orderBy('commentCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets avec le plus de commentaires
     *
     * @param int $limit
     * @return array
     */
    public function findTicketsWithMostComments(int $limit = 10): array
    {
        return $this->createQueryBuilder('c')
            ->select(
                't.id',
                't.title',
                'COUNT(c.id) as commentCount'
            )
            ->join('c.ticket', 't')
            ->groupBy('t.id')
            ->orderBy('commentCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les commentaires modifiés (mis à jour après création)
     *
     * @return Comment[]
     */
    public function findModified(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.updatedAt > c.createdAt')
            ->orderBy('c.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les commentaires créés dans une période donnée
     *
     * @param \DateTimeInterface $startDate
     * @param \DateTimeInterface $endDate
     * @return int
     */
    public function countBetweenDates(\DateTimeInterface $startDate, \DateTimeInterface $endDate): int
    {
        return $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.createdAt >= :startDate')
            ->andWhere('c.createdAt <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getSingleScalarResult();
    }
}