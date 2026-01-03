<?php

namespace App\Controller;

use App\Entity\Ticket;
use App\Entity\Comment;
use App\Form\TicketType;
use App\Form\CommentType;
use App\Repository\TicketRepository;
use App\Service\LLMService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ticket')]
#[IsGranted('ROLE_USER')]
class TicketController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TicketRepository $ticketRepository,
        private LLMService $llmService,
        private NotificationService $notificationService,
        private \App\Repository\UserRepository $userRepository
    ) {
    }

    /**
     * Liste tous les tickets (selon les permissions)
     */
    #[Route('', name: 'ticket_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->getUser();

        // Récupération des filtres depuis la requête
        $filters = [
            'status' => $request->query->get('status'),
            'priority' => $request->query->get('priority'),
            'category' => $request->query->get('category'),
            'query' => $request->query->get('q'),
        ];

        // Filtrage selon le rôle
        if ($this->isGranted('ROLE_ADMIN')) {
            // Admin voit tous les tickets
            $tickets = $this->ticketRepository->findWithFilters($filters);
        } elseif ($this->isGranted('ROLE_TECHNICIAN')) {
            // Technicien voit ses tickets assignés
            $filters['assignedTo'] = $user;
            $tickets = $this->ticketRepository->findWithFilters($filters);
        } else {
            // Utilisateur voit ses propres tickets
            $filters['creator'] = $user;
            $tickets = $this->ticketRepository->findWithFilters($filters);
        }

        return $this->render('ticket/index.html.twig', [
            'tickets' => $tickets,
            'filters' => $filters,
        ]);
    }

    /**
     * Crée un nouveau ticket avec analyse IA automatique
     */
    #[Route('/new', name: 'ticket_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $ticket = new Ticket();
        $ticket->setCreator($this->getUser());

        $form = $this->createForm(TicketType::class, $ticket);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            
            // ==========================================
            // ANALYSE IA AUTOMATIQUE
            // ==========================================
            if ($this->llmService->isAvailable()) {
                try {
                    $analysis = $this->llmService->analyzeTicket($ticket);

                    // Enrichissement du ticket avec les données IA
                    $ticket->setAiSummary($analysis['summary']);
                    $ticket->setAiKeywords($analysis['keywords']);
                    $ticket->setAiSuggestedPriority($analysis['suggestedPriority']);
                    $ticket->setAiSuggestedSolution($analysis['suggestedSolution']);
                    $ticket->setAiAnalyzed(true);

                    // Utiliser la priorité suggérée si aucune n'est définie
                    if ($analysis['suggestedPriority'] && !$ticket->getPriority()) {
                        $ticket->setPriority($analysis['suggestedPriority']);
                    }

                    $this->addFlash('success', '✅ Ticket créé et analysé automatiquement par l\'IA');

                } catch (\Exception $e) {
                    $this->addFlash('warning', '⚠️ Ticket créé mais l\'analyse IA a échoué');
                }
            }

            $this->entityManager->persist($ticket);
            $this->entityManager->flush();

            // Notifier les techniciens si haute priorité
            if (in_array($ticket->getPriority(), [Ticket::PRIORITY_CRITICAL, Ticket::PRIORITY_HIGH])) {
                $this->notificationService->notifyTechniciansNewTicket($ticket);
            }

            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        return $this->render('ticket/new.html.twig', [
            'ticket' => $ticket,
            'form' => $form,
            'ai_available' => $this->llmService->isAvailable(),
        ]);
    }

    /**
     * Affiche les détails d'un ticket
     */
    #[Route('/{id}', name: 'ticket_show', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function show(Request $request, Ticket $ticket): Response
    {
        // Vérification des droits d'accès
        $this->denyAccessUnlessGranted('view', $ticket);

        // Pour les admins, fournir la liste des techniciens disponibles
        $technicians = null;
        if ($this->isGranted('ROLE_ADMIN')) {
            $technicians = $this->userRepository->findActiveTechnicians();
        }

        // Formulaire d'ajout de commentaire
        $comment = new Comment();
        $comment->setTicket($ticket);
        $comment->setAuthor($this->getUser());

        $commentForm = $this->createForm(CommentType::class, $comment);
        $commentForm->handleRequest($request);

        if ($commentForm->isSubmitted() && $commentForm->isValid()) {
            $this->entityManager->persist($comment);
            $this->entityManager->flush();

            // Notifier les intéressés
            $this->notificationService->notifyNewComment($comment);

            $this->addFlash('success', 'Commentaire ajouté avec succès');

            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        // Résumé IA des commentaires (si plus de 5 commentaires)
        $commentsSummary = null;
        if ($request->query->get('summarize') && count($ticket->getComments()) > 5) {
            $commentsSummary = $this->llmService->summarizeComments($ticket->getComments()->toArray());
        }

        // Tickets similaires
        $similarTickets = $this->ticketRepository->findSimilar($ticket, 3);

        return $this->render('ticket/show.html.twig', [
            'ticket' => $ticket,
            'comment_form' => $commentForm,
            'comments_summary' => $commentsSummary,
            'similar_tickets' => $similarTickets,
            'ai_available' => $this->llmService->isAvailable(),
            'technicians' => $technicians,
        ]);
    }

    /**
     * Édite un ticket existant
     */
    #[Route('/{id}/edit', name: 'ticket_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Ticket $ticket): Response
    {
        $this->denyAccessUnlessGranted('edit', $ticket);

        $form = $this->createForm(TicketType::class, $ticket);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', 'Ticket mis à jour avec succès');

            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        return $this->render('ticket/edit.html.twig', [
            'ticket' => $ticket,
            'form' => $form,
        ]);
    }

    /**
     * Change le statut d'un ticket
     */
    #[Route('/{id}/status/{status}', name: 'ticket_change_status', methods: ['POST'])]
    #[IsGranted('ROLE_TECHNICIAN')]
    public function changeStatus(Request $request, Ticket $ticket, string $status): Response
    {
        $this->denyAccessUnlessGranted('edit', $ticket);

        // Vérifier le token CSRF
        if (!$this->isCsrfTokenValid('status-' . $ticket->getId(), $request->request->get('_token'))) {
            $this->addFlash('error', 'Token CSRF invalide');
            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        if (in_array($status, Ticket::getAvailableStatuses())) {
            $oldStatus = $ticket->getStatus();
            $ticket->setStatus($status);
            $this->entityManager->flush();

            // Notifier le changement de statut
            $this->notificationService->notifyStatusChange($ticket);

            $this->addFlash('success', sprintf('Statut changé de "%s" à "%s"', $oldStatus, $status));
        } else {
            $this->addFlash('error', 'Statut invalide');
        }

        return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
    }

    /**
     * Assigne un ticket à un technicien
     */
    #[Route('/{id}/assign', name: 'ticket_assign', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function assign(Request $request, Ticket $ticket): Response
    {
        $technicianId = $request->request->get('technician_id');
        
        if (!$technicianId) {
            $this->addFlash('error', 'Aucun technicien sélectionné');
            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        $technician = $this->entityManager->getRepository(\App\Entity\User::class)->find($technicianId);

        if (!$technician || !$technician->isTechnician()) {
            $this->addFlash('error', 'Technicien invalide');
            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        $ticket->setAssignedTo($technician);
        $this->entityManager->flush();

        // Notifier l'assignation
        $this->notificationService->notifyAssignment($ticket, $technician);

        $this->addFlash('success', sprintf('Ticket assigné à %s', $technician->getFullName()));

        return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
    }

    /**
     * Supprime un ticket
     */
    #[Route('/{id}/delete', name: 'ticket_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Ticket $ticket): Response
    {
        if ($this->isCsrfTokenValid('delete' . $ticket->getId(), $request->request->get('_token'))) {
            $this->entityManager->remove($ticket);
            $this->entityManager->flush();

            $this->addFlash('success', 'Ticket supprimé avec succès');
        }

        return $this->redirectToRoute('ticket_index');
    }

    /**
     * Réanalyse un ticket avec l'IA
     */
    #[Route('/{id}/reanalyze', name: 'ticket_reanalyze', methods: ['POST'])]
    #[IsGranted('ROLE_TECHNICIAN')]
    public function reanalyze(Request $request, Ticket $ticket): Response
    {
        if (!$this->llmService->isAvailable()) {
            $this->addFlash('error', 'Le service IA n\'est pas disponible');
            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        if (!$this->isCsrfTokenValid('reanalyze-' . $ticket->getId(), $request->request->get('_token'))) {
            $this->addFlash('error', 'Token CSRF invalide');
            return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
        }

        try {
            $analysis = $this->llmService->analyzeTicket($ticket);

            $ticket->setAiSummary($analysis['summary']);
            $ticket->setAiKeywords($analysis['keywords']);
            $ticket->setAiSuggestedPriority($analysis['suggestedPriority']);
            $ticket->setAiSuggestedSolution($analysis['suggestedSolution']);
            $ticket->setAiAnalyzed(true);

            $this->entityManager->flush();

            $this->addFlash('success', 'Ticket réanalysé avec succès par l\'IA');

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de l\'analyse IA: ' . $e->getMessage());
        }

        return $this->redirectToRoute('ticket_show', ['id' => $ticket->getId()]);
    }

    /**
     * Génère une réponse automatique IA (AJAX)
     */
    #[Route('/{id}/auto-response', name: 'ticket_auto_response', methods: ['POST'])]
    #[IsGranted('ROLE_TECHNICIAN')]
    public function generateAutoResponse(Ticket $ticket): JsonResponse
    {
        if (!$this->llmService->isAvailable()) {
            return $this->json(['error' => 'Service IA indisponible'], 503);
        }

        try {
            $response = $this->llmService->generateAutoResponse($ticket);

            return $this->json([
                'success' => true,
                'response' => $response,
            ]);

        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors de la génération: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Résume les commentaires d'un ticket (AJAX)
     */
    #[Route('/{id}/summarize-comments', name: 'ticket_summarize_comments', methods: ['POST'])]
    #[IsGranted('ROLE_TECHNICIAN')]
    public function summarizeComments(Ticket $ticket): JsonResponse
    {
        if (!$this->llmService->isAvailable()) {
            return $this->json(['error' => 'Service IA indisponible'], 503);
        }

        try {
            $summary = $this->llmService->summarizeComments($ticket->getComments()->toArray());

            return $this->json([
                'success' => true,
                'summary' => $summary,
            ]);

        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors du résumé: ' . $e->getMessage()], 500);
        }
    }
}