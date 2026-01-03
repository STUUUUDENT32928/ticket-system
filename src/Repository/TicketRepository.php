<?php

namespace App\Repository;

use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * Trouve tous les tickets assignés à un technicien
     *
     * @param User $technician
     * @return Ticket[]
     */
    public function findByTechnician(User $technician): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.assignedTo = :technician')
            ->setParameter('technician', $technician)
            ->orderBy('t.priority', 'DESC')
            ->addOrderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve tous les tickets créés par un utilisateur
     *
     * @param User $user
     * @return Ticket[]
     */
    public function findByCreator(User $user): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.creator = :user')
            ->setParameter('user', $user)
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets non assignés
     *
     * @return Ticket[]
     */
    public function findUnassigned(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.assignedTo IS NULL')
            ->andWhere('t.status != :closed')
            ->setParameter('closed', Ticket::STATUS_CLOSED)
            ->orderBy('t.priority', 'DESC')
            ->addOrderBy('t.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets critiques non résolus
     *
     * @return Ticket[]
     */
    public function findCriticalUnresolved(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.priority = :critical')
            ->andWhere('t.status NOT IN (:resolvedStatuses)')
            ->setParameter('critical', Ticket::PRIORITY_CRITICAL)
            ->setParameter('resolvedStatuses', [Ticket::STATUS_RESOLVED, Ticket::STATUS_CLOSED])
            ->orderBy('t.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche de tickets par mots-clés dans titre ou description
     *
     * @param string $query
     * @return Ticket[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.title LIKE :query')
            ->orWhere('t.description LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets avec filtres avancés
     *
     * @param array $filters
     * @return Ticket[]
     */
    public function findWithFilters(array $filters): array
    {
        $qb = $this->createQueryBuilder('t')
            ->leftJoin('t.category', 'c')
            ->leftJoin('t.creator', 'cr')
            ->leftJoin('t.assignedTo', 'a');

        if (isset($filters['status']) && $filters['status']) {
            $qb->andWhere('t.status = :status')
               ->setParameter('status', $filters['status']);
        }

        if (isset($filters['priority']) && $filters['priority']) {
            $qb->andWhere('t.priority = :priority')
               ->setParameter('priority', $filters['priority']);
        }

        if (isset($filters['category']) && $filters['category']) {
            $qb->andWhere('t.category = :category')
               ->setParameter('category', $filters['category']);
        }

        if (isset($filters['assignedTo']) && $filters['assignedTo']) {
            $qb->andWhere('t.assignedTo = :assignedTo')
               ->setParameter('assignedTo', $filters['assignedTo']);
        }

        if (isset($filters['creator']) && $filters['creator']) {
            $qb->andWhere('t.creator = :creator')
               ->setParameter('creator', $filters['creator']);
        }

        if (isset($filters['dateFrom']) && $filters['dateFrom']) {
            $qb->andWhere('t.createdAt >= :dateFrom')
               ->setParameter('dateFrom', $filters['dateFrom']);
        }

        if (isset($filters['dateTo']) && $filters['dateTo']) {
            $qb->andWhere('t.createdAt <= :dateTo')
               ->setParameter('dateTo', $filters['dateTo']);
        }

        if (isset($filters['aiAnalyzed']) && $filters['aiAnalyzed'] !== null) {
            $qb->andWhere('t.aiAnalyzed = :aiAnalyzed')
               ->setParameter('aiAnalyzed', $filters['aiAnalyzed']);
        }

        if (isset($filters['query']) && $filters['query']) {
            $qb->andWhere('t.title LIKE :query OR t.description LIKE :query')
               ->setParameter('query', '%' . $filters['query'] . '%');
        }

        return $qb->orderBy('t.createdAt', 'DESC')
                  ->getQuery()
                  ->getResult();
    }

    /**
     * Trouve les tickets récemment mis à jour
     *
     * @param int $limit
     * @return Ticket[]
     */
    public function findRecentlyUpdated(int $limit = 10): array
    {
        return $this->createQueryBuilder('t')
            ->orderBy('t.updatedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets en attente depuis X jours
     *
     * @param int $days
     * @return Ticket[]
     */
    public function findStale(int $days = 7): array
    {
        $date = new \DateTime("-{$days} days");

        return $this->createQueryBuilder('t')
            ->where('t.updatedAt < :date')
            ->andWhere('t.status NOT IN (:closedStatuses)')
            ->setParameter('date', $date)
            ->setParameter('closedStatuses', [Ticket::STATUS_RESOLVED, Ticket::STATUS_CLOSED])
            ->orderBy('t.updatedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les tickets par statut
     *
     * @return array
     */
    public function countByStatus(): array
    {
        $results = $this->createQueryBuilder('t')
            ->select('t.status, COUNT(t.id) as count')
            ->groupBy('t.status')
            ->getQuery()
            ->getResult();

        $counts = [
            Ticket::STATUS_OPEN => 0,
            Ticket::STATUS_IN_PROGRESS => 0,
            Ticket::STATUS_RESOLVED => 0,
            Ticket::STATUS_CLOSED => 0,
        ];

        foreach ($results as $result) {
            $counts[$result['status']] = (int) $result['count'];
        }

        return $counts;
    }

    /**
     * Compte les tickets par priorité
     *
     * @return array
     */
    public function countByPriority(): array
    {
        $results = $this->createQueryBuilder('t')
            ->select('t.priority, COUNT(t.id) as count')
            ->groupBy('t.priority')
            ->getQuery()
            ->getResult();

        $counts = [
            Ticket::PRIORITY_LOW => 0,
            Ticket::PRIORITY_MEDIUM => 0,
            Ticket::PRIORITY_HIGH => 0,
            Ticket::PRIORITY_CRITICAL => 0,
        ];

        foreach ($results as $result) {
            $counts[$result['priority']] = (int) $result['count'];
        }

        return $counts;
    }

    /**
     * Compte les tickets par catégorie
     *
     * @return array
     */
    public function countByCategory(): array
    {
        return $this->createQueryBuilder('t')
            ->select('c.name as category, COUNT(t.id) as count')
            ->join('t.category', 'c')
            ->groupBy('c.id')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets similaires basés sur la catégorie et les mots-clés IA
     *
     * @param Ticket $ticket
     * @param int $limit
     * @return Ticket[]
     */
    public function findSimilar(Ticket $ticket, int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('t')
            ->where('t.id != :currentTicket')
            ->andWhere('t.category = :category')
            ->setParameter('currentTicket', $ticket->getId())
            ->setParameter('category', $ticket->getCategory())
            ->setMaxResults($limit);

        // Si le ticket a des mots-clés IA, on peut affiner la recherche
        if ($ticket->getAiKeywords()) {
            // Pour une vraie recherche de similarité, utilisez Elasticsearch
            // Ici on fait une recherche basique par catégorie
            $qb->orderBy('t.createdAt', 'DESC');
        } else {
            $qb->orderBy('t.createdAt', 'DESC');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Calcule le temps moyen de résolution en heures
     *
     * @return float|null
     */
    public function getAverageResolutionTime(): ?float
    {
        $result = $this->createQueryBuilder('t')
            ->select('AVG(TIMESTAMPDIFF(HOUR, t.createdAt, t.resolvedAt)) as avgTime')
            ->where('t.resolvedAt IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? round((float) $result, 2) : null;
    }

    /**
     * Trouve les tickets créés aujourd'hui
     *
     * @return Ticket[]
     */
    public function findCreatedToday(): array
    {
        $today = new \DateTime('today');

        return $this->createQueryBuilder('t')
            ->where('t.createdAt >= :today')
            ->setParameter('today', $today)
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets créés cette semaine
     *
     * @return Ticket[]
     */
    public function findCreatedThisWeek(): array
    {
        $startOfWeek = new \DateTime('monday this week');

        return $this->createQueryBuilder('t')
            ->where('t.createdAt >= :startOfWeek')
            ->setParameter('startOfWeek', $startOfWeek)
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des tickets par jour sur les N derniers jours
     *
     * @param int $days
     * @return array
     */
    public function getTicketsPerDay(int $days = 30): array
    {
        $startDate = new \DateTime("-{$days} days");
        $conn = $this->getEntityManager()->getConnection();
        $sql = 'SELECT DATE(t.created_at) as date, COUNT(t.id) as count '
             . 'FROM ticket t '
             . 'WHERE t.created_at >= :startDate '
             . 'GROUP BY date '
             . 'ORDER BY date ASC';

        $stmt = $conn->prepare($sql);
        $rows = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d H:i:s'),
        ])->fetchAllAssociative();

        foreach ($rows as &$row) {
            $row['count'] = (int) $row['count'];
        }

        return $rows;
    }

    /**
     * Temps de résolution moyen par jour sur les N derniers jours
     *
     * @param int $days
     * @return array
     */
    public function getResolutionTimePerDay(int $days = 30): array
    {
        $startDate = new \DateTime("-{$days} days");
        $conn = $this->getEntityManager()->getConnection();
        $sql = 'SELECT DATE(t.resolved_at) as date, AVG(TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at)) as avgTime '
             . 'FROM ticket t '
             . 'WHERE t.resolved_at >= :startDate AND t.resolved_at IS NOT NULL '
             . 'GROUP BY date '
             . 'ORDER BY date ASC';

        $stmt = $conn->prepare($sql);
        $rows = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d H:i:s'),
        ])->fetchAllAssociative();

        foreach ($rows as &$row) {
            $row['avgTime'] = $row['avgTime'] !== null ? (float) $row['avgTime'] : null;
        }

        return $rows;
    }

    /**
     * Trouve les tickets analysés par l'IA
     *
     * @return Ticket[]
     */
    public function findAiAnalyzed(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.aiAnalyzed = :analyzed')
            ->setParameter('analyzed', true)
            ->orderBy('t.aiAnalyzedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets avec une priorité IA différente de la priorité actuelle
     *
     * @return Ticket[]
     */
    public function findWithDifferentAiPriority(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.aiSuggestedPriority IS NOT NULL')
            ->andWhere('t.aiSuggestedPriority != t.priority')
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte le nombre de tickets analysés par IA
     *
     * @return int
     */
    public function countAiAnalyzed(): int
    {
        return $this->count(['aiAnalyzed' => true]);
    }

    /**
     * Taux d'utilisation de l'IA (pourcentage)
     *
     * @return float
     */
    public function getAiUsageRate(): float
    {
        $total = $this->count([]);
        $analyzed = $this->countAiAnalyzed();

        return $total > 0 ? round(($analyzed / $total) * 100, 2) : 0;
    }
}