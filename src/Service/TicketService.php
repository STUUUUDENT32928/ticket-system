<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\User;
use App\Repository\TicketRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service métier pour la gestion des tickets
 * Logique business centralisée
 */
class TicketService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private NotificationService $notificationService
    ) {
    }

    /**
     * Créer un nouveau ticket
     */
    public function createTicket(Ticket $ticket): Ticket
    {
        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        return $ticket;
    }

    /**
     * Assigner automatiquement un ticket au technicien le moins chargé
     */
    public function autoAssignTicket(Ticket $ticket): bool
    {
        $technician = $this->userRepository->findLeastBusyTechnician();

        if (!$technician) {
            return false;
        }

        $ticket->setAssignedTo($technician);
        $this->entityManager->flush();

        // Notifier le technicien
        $this->notificationService->notifyAssignment($ticket, $technician);

        return true;
    }

    /**
     * Changer le statut d'un ticket
     */
    public function changeStatus(Ticket $ticket, string $newStatus): void
    {
        $oldStatus = $ticket->getStatus();
        $ticket->setStatus($newStatus);
        $this->entityManager->flush();

        // Notifier le changement
        $this->notificationService->notifyStatusChange($ticket);
    }

    /**
     * Fermer un ticket
     */
    public function closeTicket(Ticket $ticket): void
    {
        $ticket->setStatus(Ticket::STATUS_CLOSED);
        $ticket->setClosedAt(new \DateTime());
        $this->entityManager->flush();

        $this->notificationService->notifyStatusChange($ticket);
    }

    /**
     * Résoudre un ticket
     */
    public function resolveTicket(Ticket $ticket): void
    {
        $ticket->setStatus(Ticket::STATUS_RESOLVED);
        $ticket->setResolvedAt(new \DateTime());
        $this->entityManager->flush();

        $this->notificationService->notifyStatusChange($ticket);
    }

    /**
     * Obtenir les tickets non assignés
     */
    public function getUnassignedTickets(): array
    {
        return $this->ticketRepository->findUnassigned();
    }

    /**
     * Obtenir les tickets critiques non résolus
     */
    public function getCriticalUnresolvedTickets(): array
    {
        return $this->ticketRepository->findCriticalUnresolved();
    }

    /**
     * Obtenir les tickets en attente depuis X jours
     */
    public function getStaleTickets(int $days = 7): array
    {
        return $this->ticketRepository->findStale($days);
    }

    /**
     * Assigner un ticket à un technicien spécifique
     */
    public function assignTicket(Ticket $ticket, User $technician): void
    {
        $ticket->setAssignedTo($technician);
        $this->entityManager->flush();

        $this->notificationService->notifyAssignment($ticket, $technician);
    }

    /**
     * Réassigner un ticket à un autre technicien
     */
    public function reassignTicket(Ticket $ticket, User $newTechnician): void
    {
        $oldTechnician = $ticket->getAssignedTo();
        $ticket->setAssignedTo($newTechnician);
        $this->entityManager->flush();

        // Notifier les deux techniciens
        $this->notificationService->notifyAssignment($ticket, $newTechnician);
    }

    /**
     * Calculer des statistiques pour un utilisateur
     */
    public function getUserStats(User $user): array
    {
        return [
            'created_count' => count($user->getCreatedTickets()),
            'assigned_count' => count($user->getAssignedTickets()),
            'resolved_count' => $this->ticketRepository->count([
                'assignedTo' => $user,
                'status' => Ticket::STATUS_RESOLVED
            ]),
            'open_count' => $this->ticketRepository->count([
                'assignedTo' => $user,
                'status' => Ticket::STATUS_OPEN
            ]),
            'in_progress_count' => $this->ticketRepository->count([
                'assignedTo' => $user,
                'status' => Ticket::STATUS_IN_PROGRESS
            ]),
        ];
    }

    /**
     * Obtenir les tickets similaires à un ticket donné
     */
    public function getSimilarTickets(Ticket $ticket, int $limit = 5): array
    {
        return $this->ticketRepository->findSimilar($ticket, $limit);
    }

    /**
     * Marquer un ticket comme urgent
     */
    public function markAsUrgent(Ticket $ticket): void
    {
        $ticket->setPriority(Ticket::PRIORITY_CRITICAL);
        $this->entityManager->flush();

        // Notifier tous les techniciens
        $this->notificationService->notifyTechniciansNewTicket($ticket);
    }

    /**
     * Archiver un ticket (changer en fermé)
     */
    public function archiveTicket(Ticket $ticket): void
    {
        $this->closeTicket($ticket);
    }

    /**
     * Obtenir les statistiques globales
     */
    public function getGlobalStats(): array
    {
        return [
            'total' => $this->ticketRepository->count([]),
            'open' => $this->ticketRepository->count(['status' => Ticket::STATUS_OPEN]),
            'in_progress' => $this->ticketRepository->count(['status' => Ticket::STATUS_IN_PROGRESS]),
            'resolved' => $this->ticketRepository->count(['status' => Ticket::STATUS_RESOLVED]),
            'closed' => $this->ticketRepository->count(['status' => Ticket::STATUS_CLOSED]),
            'unassigned' => count($this->getUnassignedTickets()),
            'critical' => $this->ticketRepository->count(['priority' => Ticket::PRIORITY_CRITICAL]),
        ];
    }

    /**
     * Vérifier si un ticket peut être supprimé
     */
    public function canDeleteTicket(Ticket $ticket): bool
    {
        // Un ticket ne peut être supprimé que s'il est fermé et n'a pas de commentaires
        return $ticket->getStatus() === Ticket::STATUS_CLOSED 
            && count($ticket->getComments()) === 0;
    }

    /**
     * Supprimer un ticket
     */
    public function deleteTicket(Ticket $ticket): void
    {
        if (!$this->canDeleteTicket($ticket)) {
            throw new \Exception('Ce ticket ne peut pas être supprimé');
        }

        $this->entityManager->remove($ticket);
        $this->entityManager->flush();
    }
}