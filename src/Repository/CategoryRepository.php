<?php

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Trouve toutes les catégories avec le nombre de tickets associés
     *
     * @return array
     */
    public function findWithTicketCount(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c AS category', 'COUNT(t.id) as ticketCount')
            ->leftJoin('c.tickets', 't')
            ->groupBy('c.id')
            ->orderBy('ticketCount', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les catégories actives (avec au moins un ticket)
     *
     * @return Category[]
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.tickets', 't')
            ->having('COUNT(t.id) > 0')
            ->groupBy('c.id')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les catégories sans tickets
     *
     * @return Category[]
     */
    public function findEmpty(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.tickets', 't')
            ->having('COUNT(t.id) = 0')
            ->groupBy('c.id')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche de catégories par nom
     *
     * @param string $query
     * @return Category[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.name LIKE :query')
            ->orWhere('c.description LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les catégories les plus utilisées
     *
     * @param int $limit
     * @return array
     */
    public function findMostUsed(int $limit = 5): array
    {
        return $this->createQueryBuilder('c')
            ->select('c', 'COUNT(t.id) as ticketCount')
            ->leftJoin('c.tickets', 't')
            ->groupBy('c.id')
            ->having('COUNT(t.id) > 0')
            ->orderBy('ticketCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques complètes par catégorie
     *
     * @return array
     */
    public function getStatistics(): array
    {
        return $this->createQueryBuilder('c')
            ->select(
                'c.id',
                'c.name',
                'c.color',
                'COUNT(DISTINCT t.id) as totalTickets',
                'SUM(CASE WHEN t.status = :open THEN 1 ELSE 0 END) as openTickets',
                'SUM(CASE WHEN t.status = :inProgress THEN 1 ELSE 0 END) as inProgressTickets',
                'SUM(CASE WHEN t.status = :resolved THEN 1 ELSE 0 END) as resolvedTickets',
                'SUM(CASE WHEN t.status = :closed THEN 1 ELSE 0 END) as closedTickets'
            )
            ->leftJoin('c.tickets', 't')
            ->setParameter('open', 'Ouvert')
            ->setParameter('inProgress', 'En cours')
            ->setParameter('resolved', 'Résolu')
            ->setParameter('closed', 'Fermé')
            ->groupBy('c.id')
            ->orderBy('totalTickets', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve une catégorie par son nom (case insensitive)
     *
     * @param string $name
     * @return Category|null
     */
    public function findOneByNameCaseInsensitive(string $name): ?Category
    {
        return $this->createQueryBuilder('c')
            ->where('LOWER(c.name) = LOWER(:name)')
            ->setParameter('name', $name)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Compte le nombre de tickets par catégorie
     *
     * @return array
     */
    public function countTicketsByCategory(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.name as category, COUNT(t.id) as count')
            ->leftJoin('c.tickets', 't')
            ->groupBy('c.id')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve toutes les catégories triées par nom
     *
     * @return Category[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('c')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}