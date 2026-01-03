<?php

namespace App\Controller;

use App\Repository\TicketRepository;
use App\Repository\UserRepository;
use App\Repository\NotificationRepository;
use App\Service\StatisticsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/dashboard')]
#[IsGranted('ROLE_USER')]
class DashboardController extends AbstractController
{
    public function __construct(
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private NotificationRepository $notificationRepository,
        private StatisticsService $statisticsService
    ) {
    }

    /**
     * Page principale du tableau de bord
     */
    #[Route('', name: 'dashboard')]
    public function index(): Response
    {
        $user = $this->getUser();

        // Statistiques générales selon le rôle
        $stats = $this->getStatsForUser($user);

        // Statistiques par priorité et statut
        $priorityStats = $this->statisticsService->getTicketsByPriority($user);
        $statusStats = $this->statisticsService->getTicketsByStatus($user);

        // Temps moyen de résolution
        $avgResolutionTime = $this->statisticsService->getAverageResolutionTime($user);

        // Tickets récents
        $recentTickets = $this->getRecentTicketsForUser($user, 5);

        // Notifications non lues
        $unreadNotifications = $this->notificationRepository->countUnreadByUser($user);

        // Statistiques IA (pour techniciens et admins)
        $aiStats = null;
        if ($this->isGranted('ROLE_TECHNICIAN')) {
            $aiStats = [
                'analyzed_count' => $this->statisticsService->getAiAnalyzedTicketsCount(),
                'usage_rate' => $this->statisticsService->getAiUsageRate(),
                'top_keywords' => $this->statisticsService->getTopAiKeywords(5),
            ];
        }

        // Données spécifiques aux techniciens
        $technicianData = null;
        if ($this->isGranted('ROLE_TECHNICIAN')) {
            $technicianData = [
                'assigned_tickets' => $this->ticketRepository->findByTechnician($user),
                'unassigned_tickets' => $this->ticketRepository->findUnassigned(),
                'critical_tickets' => $this->ticketRepository->findCriticalUnresolved(),
            ];
        }

        // Données spécifiques aux admins
        $adminData = null;
        if ($this->isGranted('ROLE_ADMIN')) {
            $adminData = [
                'top_technicians' => $this->statisticsService->getTopTechnicians(5),
                'tickets_by_category' => $this->statisticsService->getTicketsByCategory(),
                'recent_activity' => $this->statisticsService->getRecentActivity(10),
            ];
        }

        return $this->render('dashboard/index.html.twig', [
            'stats' => $stats,
            'priority_stats' => $priorityStats,
            'status_stats' => $statusStats,
            'avg_resolution_time' => $avgResolutionTime,
            'recent_tickets' => $recentTickets,
            'unread_notifications' => $unreadNotifications,
            'ai_stats' => $aiStats,
            'technician_data' => $technicianData,
            'admin_data' => $adminData,
        ]);
    }

    /**
     * Page d'analytiques avancées (Admin seulement)
     */
    #[Route('/analytics', name: 'dashboard_analytics')]
    #[IsGranted('ROLE_ADMIN')]
    public function analytics(): Response
    {
        // Données pour les graphiques
        $ticketsPerDay = $this->statisticsService->getTicketsPerDay(30);
        $resolutionTimePerDay = $this->statisticsService->getResolutionTimePerDay(30);
        $ticketsByCategory = $this->statisticsService->getTicketsByCategory();
        $technicianPerformance = $this->statisticsService->getTechnicianPerformance();

        // Statistiques IA détaillées
        $aiStats = [
            'total_analyzed' => $this->statisticsService->getAiAnalyzedTicketsCount(),
            'usage_rate' => $this->statisticsService->getAiUsageRate(),
            'top_keywords' => $this->statisticsService->getTopAiKeywords(20),
            'priority_accuracy' => $this->statisticsService->getAutoPriorityAccuracy(),
        ];

        return $this->render('dashboard/analytics.html.twig', [
            'tickets_per_day' => $ticketsPerDay,
            'resolution_time_per_day' => $resolutionTimePerDay,
            'tickets_by_category' => $ticketsByCategory,
            'technician_performance' => $technicianPerformance,
            'ai_stats' => $aiStats,
        ]);
    }

    // ==========================================
    // MÉTHODES PRIVÉES
    // ==========================================

    /**
     * Récupère les statistiques adaptées au rôle de l'utilisateur
     */
    private function getStatsForUser($user): array
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            // Admin voit tout
            return [
                'total' => $this->ticketRepository->count([]),
                'open' => $this->ticketRepository->count(['status' => 'Ouvert']),
                'in_progress' => $this->ticketRepository->count(['status' => 'En cours']),
                'resolved' => $this->ticketRepository->count(['status' => 'Résolu']),
                'critical' => $this->ticketRepository->count(['priority' => 'Critique']),
            ];
        }

        if ($this->isGranted('ROLE_TECHNICIAN')) {
            // Technicien voit ses tickets assignés
            return [
                'total' => $this->ticketRepository->count(['assignedTo' => $user]),
                'open' => $this->ticketRepository->count(['assignedTo' => $user, 'status' => 'Ouvert']),
                'in_progress' => $this->ticketRepository->count(['assignedTo' => $user, 'status' => 'En cours']),
                'resolved' => $this->ticketRepository->count(['assignedTo' => $user, 'status' => 'Résolu']),
                'critical' => $this->ticketRepository->count(['assignedTo' => $user, 'priority' => 'Critique']),
            ];
        }

        // Utilisateur normal voit ses propres tickets
        return [
            'total' => $this->ticketRepository->count(['creator' => $user]),
            'open' => $this->ticketRepository->count(['creator' => $user, 'status' => 'Ouvert']),
            'in_progress' => $this->ticketRepository->count(['creator' => $user, 'status' => 'En cours']),
            'resolved' => $this->ticketRepository->count(['creator' => $user, 'status' => 'Résolu']),
            'critical' => $this->ticketRepository->count(['creator' => $user, 'priority' => 'Critique']),
        ];
    }

    /**
     * Récupère les tickets récents selon le rôle
     */
    private function getRecentTicketsForUser($user, int $limit): array
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->ticketRepository->findBy([], ['createdAt' => 'DESC'], $limit);
        }

        if ($this->isGranted('ROLE_TECHNICIAN')) {
            return $this->ticketRepository->findBy(
                ['assignedTo' => $user],
                ['createdAt' => 'DESC'],
                $limit
            );
        }

        return $this->ticketRepository->findBy(
            ['creator' => $user],
            ['createdAt' => 'DESC'],
            $limit
        );
    }
}