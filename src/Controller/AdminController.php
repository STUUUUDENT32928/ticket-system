<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Repository\TicketRepository;
use App\Repository\CategoryRepository;
use App\Service\StatisticsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private TicketRepository $ticketRepository,
        private CategoryRepository $categoryRepository,
        private StatisticsService $statisticsService
    ) {
    }

    /**
     * Page d'accueil de l'administration
     */
    #[Route('', name: 'admin_index')]
    public function index(): Response
    {
        // Statistiques globales
        $stats = [
            'total_users' => $this->userRepository->count([]),
            'total_tickets' => $this->ticketRepository->count([]),
            'total_categories' => $this->categoryRepository->count([]),
            'active_technicians' => count($this->userRepository->findActiveTechnicians()),
            'unassigned_tickets' => count($this->ticketRepository->findUnassigned()),
            'critical_tickets' => count($this->ticketRepository->findCriticalUnresolved()),
        ];

        // Statistiques utilisateurs par rôle
        $usersByRole = $this->userRepository->countByRole();

        // Statistiques tickets
        $ticketsByStatus = $this->ticketRepository->countByStatus();
        $ticketsByPriority = $this->ticketRepository->countByPriority();

        // Top techniciens
        $topTechnicians = $this->statisticsService->getTopTechnicians(5);

        // Activité récente
        $recentActivity = $this->statisticsService->getRecentActivity(10);

        return $this->render('admin/index.html.twig', [
            'stats' => $stats,
            'users_by_role' => $usersByRole,
            'tickets_by_status' => $ticketsByStatus,
            'tickets_by_priority' => $ticketsByPriority,
            'top_technicians' => $topTechnicians,
            'recent_activity' => $recentActivity,
        ]);
    }

    /**
     * Liste des utilisateurs
     */
    #[Route('/users', name: 'admin_users')]
    public function users(): Response
    {
        $users = $this->userRepository->findBy([], ['lastName' => 'ASC', 'firstName' => 'ASC']);

        return $this->render('admin/users.html.twig', [
            'users' => $users,
        ]);
    }

    /**
     * Liste des catégories
     */
    #[Route('/categories', name: 'admin_categories')]
    public function categories(): Response
    {
        $categories = $this->categoryRepository->findWithTicketCount();

        return $this->render('admin/categories.html.twig', [
            'categories' => $categories,
        ]);
    }

    /**
     * Statistiques globales détaillées
     */
    #[Route('/statistics', name: 'admin_statistics')]
    public function statistics(): Response
    {
        // Statistiques tickets
        $ticketStats = [
            'per_day' => $this->statisticsService->getTicketsPerDay(30),
            'resolution_time' => $this->statisticsService->getResolutionTimePerDay(30),
            'by_category' => $this->statisticsService->getTicketsByCategory(),
            'avg_resolution' => $this->statisticsService->getAverageResolutionTime(null),
        ];

        // Statistiques techniciens
        $technicianStats = [
            'performance' => $this->statisticsService->getTechnicianPerformance(),
            'top_performers' => $this->statisticsService->getTopTechnicians(10),
        ];

        // Statistiques IA
        $aiStats = [
            'total_analyzed' => $this->statisticsService->getAiAnalyzedTicketsCount(),
            'usage_rate' => $this->statisticsService->getAiUsageRate(),
            'top_keywords' => $this->statisticsService->getTopAiKeywords(20),
            'priority_accuracy' => $this->statisticsService->getAutoPriorityAccuracy(),
        ];

        // Statistiques catégories
        $categoryStats = $this->categoryRepository->getStatistics();

        return $this->render('admin/statistics.html.twig', [
            'ticket_stats' => $ticketStats,
            'technician_stats' => $technicianStats,
            'ai_stats' => $aiStats,
            'category_stats' => $categoryStats,
        ]);
    }

    /**
     * Paramètres système
     */
    #[Route('/settings', name: 'admin_settings')]
    public function settings(): Response
    {
        // Informations système
        $systemInfo = [
            'php_version' => phpversion(),
            'symfony_version' => \Symfony\Component\HttpKernel\Kernel::VERSION,
            'database' => $this->entityManager->getConnection()->getDatabase(),
            'env' => $_ENV['APP_ENV'] ?? 'unknown',
        ];

        return $this->render('admin/settings.html.twig', [
            'system_info' => $systemInfo,
        ]);
    }

    /**
     * Rapport d'activité
     */
    #[Route('/reports', name: 'admin_reports')]
    public function reports(): Response
    {
        // Tickets créés par période
        $ticketsToday = $this->ticketRepository->findCreatedToday();
        $ticketsThisWeek = $this->ticketRepository->findCreatedThisWeek();

        // Statistiques de performance
        $avgResolutionTime = $this->statisticsService->getAverageResolutionTime(null);
        
        // Tickets en attente depuis longtemps
        $staleTickets = $this->ticketRepository->findStale(7);

        // Distribution par catégorie
        $ticketsByCategory = $this->statisticsService->getTicketsByCategory();

        return $this->render('admin/reports.html.twig', [
            'tickets_today' => $ticketsToday,
            'tickets_this_week' => $ticketsThisWeek,
            'avg_resolution_time' => $avgResolutionTime,
            'stale_tickets' => $staleTickets,
            'tickets_by_category' => $ticketsByCategory,
        ]);
    }

    /**
     * Gestion des tickets non assignés
     */
    #[Route('/unassigned-tickets', name: 'admin_unassigned_tickets')]
    public function unassignedTickets(): Response
    {
        $unassignedTickets = $this->ticketRepository->findUnassigned();
        $availableTechnicians = $this->userRepository->findActiveTechnicians();

        return $this->render('admin/unassigned_tickets.html.twig', [
            'tickets' => $unassignedTickets,
            'technicians' => $availableTechnicians,
        ]);
    }

    /**
     * Assignation automatique des tickets
     */
    #[Route('/auto-assign-tickets', name: 'admin_auto_assign', methods: ['POST'])]
    public function autoAssignTickets(): Response
    {
        $unassignedTickets = $this->ticketRepository->findUnassigned();
        $assignedCount = 0;

        foreach ($unassignedTickets as $ticket) {
            // Trouver le technicien le moins chargé
            $technician = $this->userRepository->findLeastBusyTechnician();
            
            if ($technician) {
                $ticket->setAssignedTo($technician);
                $assignedCount++;
            }
        }

        if ($assignedCount > 0) {
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('%d ticket(s) assigné(s) automatiquement', $assignedCount));
        } else {
            $this->addFlash('warning', 'Aucun ticket à assigner ou aucun technicien disponible');
        }

        return $this->redirectToRoute('admin_unassigned_tickets');
    }

    /**
     * Nettoyage des anciennes données
     */
    #[Route('/cleanup', name: 'admin_cleanup', methods: ['POST'])]
    public function cleanup(): Response
    {
        // Supprimer les anciennes notifications lues (30 jours)
        $deletedNotifications = $this->entityManager
            ->getRepository(\App\Entity\Notification::class)
            ->createQueryBuilder('n')
            ->delete()
            ->where('n.createdAt < :date')
            ->andWhere('n.isRead = :read')
            ->setParameter('date', new \DateTime('-30 days'))
            ->setParameter('read', true)
            ->getQuery()
            ->execute();

        $this->addFlash('success', sprintf(
            'Nettoyage effectué: %d notification(s) supprimée(s)',
            $deletedNotifications
        ));

        return $this->redirectToRoute('admin_settings');
    }
}