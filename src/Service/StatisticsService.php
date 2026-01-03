<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service de calcul des statistiques du système
 * Gère les métriques business et les statistiques IA
 */
class StatisticsService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TicketRepository $ticketRepository
    ) {
    }

    /**
     * Nombre de tickets par priorité
     */
    public function getTicketsByPriority($user = null): array
    {
        $qb = $this->ticketRepository->createQueryBuilder('t')
            ->select('t.priority, COUNT(t.id) as count')
            ->groupBy('t.priority');

        if ($user && !in_array('ROLE_ADMIN', $user->getRoles())) {
            if (in_array('ROLE_TECHNICIAN', $user->getRoles())) {
                $qb->where('t.assignedTo = :user')->setParameter('user', $user);
            } else {
                $qb->where('t.creator = :user')->setParameter('user', $user);
            }
        }

        $results = $qb->getQuery()->getResult();

        $stats = [
            Ticket::PRIORITY_LOW => 0,
            Ticket::PRIORITY_MEDIUM => 0,
            Ticket::PRIORITY_HIGH => 0,
            Ticket::PRIORITY_CRITICAL => 0,
        ];

        foreach ($results as $result) {
            $stats[$result['priority']] = (int) $result['count'];
        }

        return $stats;
    }

    /**
     * Nombre de tickets par statut
     */
    public function getTicketsByStatus($user = null): array
    {
        $qb = $this->ticketRepository->createQueryBuilder('t')
            ->select('t.status, COUNT(t.id) as count')
            ->groupBy('t.status');

        if ($user && !in_array('ROLE_ADMIN', $user->getRoles())) {
            if (in_array('ROLE_TECHNICIAN', $user->getRoles())) {
                $qb->where('t.assignedTo = :user')->setParameter('user', $user);
            } else {
                $qb->where('t.creator = :user')->setParameter('user', $user);
            }
        }

        $results = $qb->getQuery()->getResult();

        $stats = [
            Ticket::STATUS_OPEN => 0,
            Ticket::STATUS_IN_PROGRESS => 0,
            Ticket::STATUS_RESOLVED => 0,
            Ticket::STATUS_CLOSED => 0,
        ];

        foreach ($results as $result) {
            $stats[$result['status']] = (int) $result['count'];
        }

        return $stats;
    }

    /**
     * Temps moyen de résolution en heures
     */
    public function getAverageResolutionTime($user = null): ?float
    {
        $qb = $this->ticketRepository->createQueryBuilder('t')
            ->select('AVG(TIMESTAMPDIFF(HOUR, t.createdAt, t.resolvedAt)) as avgTime')
            ->where('t.resolvedAt IS NOT NULL');

        if ($user && !in_array('ROLE_ADMIN', $user->getRoles())) {
            if (in_array('ROLE_TECHNICIAN', $user->getRoles())) {
                $qb->andWhere('t.assignedTo = :user')->setParameter('user', $user);
            } else {
                $qb->andWhere('t.creator = :user')->setParameter('user', $user);
            }
        }

        $result = $qb->getQuery()->getSingleScalarResult();

        return $result ? round((float) $result, 2) : null;
    }

    /**
     * Nombre de tickets analysés par l'IA
     */
    public function getAiAnalyzedTicketsCount(): int
    {
        return $this->ticketRepository->count(['aiAnalyzed' => true]);
    }

    /**
     * Taux d'utilisation de l'IA (pourcentage)
     */
    public function getAiUsageRate(): float
    {
        $totalTickets = $this->ticketRepository->count([]);
        $analyzedTickets = $this->getAiAnalyzedTicketsCount();

        return $totalTickets > 0 ? round(($analyzedTickets / $totalTickets) * 100, 2) : 0;
    }

    /**
     * Top N mots-clés IA les plus fréquents
     */
    public function getTopAiKeywords(int $limit = 10): array
    {
        $tickets = $this->ticketRepository->findBy(['aiAnalyzed' => true]);

        $keywordFrequency = [];

        foreach ($tickets as $ticket) {
            $keywords = $ticket->getAiKeywords();
            if ($keywords) {
                foreach ($keywords as $keyword) {
                    $keyword = strtolower(trim($keyword));
                    if (!isset($keywordFrequency[$keyword])) {
                        $keywordFrequency[$keyword] = 0;
                    }
                    $keywordFrequency[$keyword]++;
                }
            }
        }

        arsort($keywordFrequency);

        return array_slice($keywordFrequency, 0, $limit, true);
    }

    /**
     * Précision de la priorisation automatique IA
     */
    public function getAutoPriorityAccuracy(): ?float
    {
        $qb = $this->ticketRepository->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.aiSuggestedPriority IS NOT NULL')
            ->andWhere('t.aiSuggestedPriority = t.priority');

        $matchingCount = (int) $qb->getQuery()->getSingleScalarResult();

        $totalWithSuggestion = $this->ticketRepository->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.aiSuggestedPriority IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        if ($totalWithSuggestion > 0) {
            return round(($matchingCount / $totalWithSuggestion) * 100, 2);
        }

        return null;
    }

    /**
     * Activité récente (derniers changements)
     */
    public function getRecentActivity(int $limit = 10): array
    {
        return $this->ticketRepository->findBy(
            [],
            ['updatedAt' => 'DESC'],
            $limit
        );
    }

    /**
     * Top N techniciens par nombre de tickets résolus
     */
    public function getTopTechnicians(int $limit = 5): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('u.id, u.firstName, u.lastName, COUNT(t.id) as resolvedCount')
            ->from('App\Entity\User', 'u')
            ->leftJoin('u.assignedTickets', 't')
            ->where('t.status = :status')
            ->setParameter('status', Ticket::STATUS_RESOLVED)
            ->groupBy('u.id')
            ->orderBy('resolvedCount', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Nombre de tickets créés par jour (N derniers jours)
     */
    public function getTicketsPerDay(int $days = 30): array
    {
        return $this->ticketRepository->getTicketsPerDay($days);
    }

    /**
     * Temps de résolution moyen par jour (N derniers jours)
     */
    public function getResolutionTimePerDay(int $days = 30): array
    {
        return $this->ticketRepository->getResolutionTimePerDay($days);
    }

    /**
     * Distribution des tickets par catégorie
     */
    public function getTicketsByCategory(): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('c.name as category, COUNT(t.id) as count')
            ->from('App\Entity\Category', 'c')
            ->leftJoin('c.tickets', 't')
            ->groupBy('c.id')
            ->orderBy('count', 'DESC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Performance des techniciens (tickets assignés vs résolus)
     */
    public function getTechnicianPerformance(): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select(
                'u.id',
                'u.firstName',
                'u.lastName',
                'COUNT(DISTINCT t.id) as totalTickets',
                'SUM(CASE WHEN t.status = :resolved THEN 1 ELSE 0 END) as resolvedTickets'
            )
            ->from('App\Entity\User', 'u')
            ->leftJoin('u.assignedTickets', 't')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_TECHNICIAN%')
            ->setParameter('resolved', Ticket::STATUS_RESOLVED)
            ->groupBy('u.id')
            ->orderBy('resolvedTickets', 'DESC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Taux de succès de l'IA (tickets avec solution IA acceptée)
     */
    public function getAiSuccessRate(): ?float
    {
        // Cette métrique nécessiterait un champ supplémentaire pour tracker
        // si la solution IA a été utilisée ou non
        // Pour l'instant, on retourne le taux d'utilisation
        return $this->getAiUsageRate();
    }

    /**
     * Temps moyen d'analyse IA (à implémenter avec tracking)
     */
    public function getAvgAiAnalysisTime(): ?float
    {
        // Nécessite un champ pour tracker le temps d'analyse
        // Pour l'instant, retourne null
        return null;
    }

    /**
     * Fonctionnalités IA les plus utilisées
     */
    public function getMostUsedAiFeatures(): array
    {
        $features = [
            'Résumé automatique' => $this->ticketRepository->count([
                'aiAnalyzed' => true,
            ]),
            'Détection de mots-clés' => $this->ticketRepository->createQueryBuilder('t')
                ->select('COUNT(t.id)')
                ->where('t.aiKeywords IS NOT NULL')
                ->getQuery()
                ->getSingleScalarResult(),
            'Priorisation intelligente' => $this->ticketRepository->createQueryBuilder('t')
                ->select('COUNT(t.id)')
                ->where('t.aiSuggestedPriority IS NOT NULL')
                ->getQuery()
                ->getSingleScalarResult(),
            'Suggestion de solutions' => $this->ticketRepository->createQueryBuilder('t')
                ->select('COUNT(t.id)')
                ->where('t.aiSuggestedSolution IS NOT NULL')
                ->getQuery()
                ->getSingleScalarResult(),
        ];

        arsort($features);
        return $features;
    }

    /**
     * Fréquence des mots-clés (version étendue)
     */
    public function getKeywordFrequency(int $limit = 20): array
    {
        return $this->getTopAiKeywords($limit);
    }

    /**
     * Précision de la prédiction de priorité
     */
    public function getPriorityPredictionAccuracy(): array
    {
        $priorities = [
            Ticket::PRIORITY_LOW,
            Ticket::PRIORITY_MEDIUM,
            Ticket::PRIORITY_HIGH,
            Ticket::PRIORITY_CRITICAL,
        ];

        $accuracy = [];

        foreach ($priorities as $priority) {
            $total = $this->ticketRepository->count([
                'aiSuggestedPriority' => $priority,
            ]);

            $correct = $this->ticketRepository->createQueryBuilder('t')
                ->select('COUNT(t.id)')
                ->where('t.aiSuggestedPriority = :priority')
                ->andWhere('t.priority = :priority')
                ->setParameter('priority', $priority)
                ->getQuery()
                ->getSingleScalarResult();

            $accuracy[$priority] = [
                'total' => $total,
                'correct' => (int) $correct,
                'rate' => $total > 0 ? round(($correct / $total) * 100, 2) : 0,
            ];
        }

        return $accuracy;
    }
}