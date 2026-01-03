<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\Ticket;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Psr\Log\LoggerInterface;

/**
 * Service de gestion des notifications
 * Gère les notifications internes et emails
 */
class NotificationService
{
    // Types de notifications
    public const TYPE_NEW_TICKET = 'new_ticket';
    public const TYPE_ASSIGNMENT = 'assignment';
    public const TYPE_STATUS_CHANGE = 'status_change';
    public const TYPE_NEW_COMMENT = 'new_comment';
    public const TYPE_TICKET_CLOSED = 'ticket_closed';
    public const TYPE_TICKET_RESOLVED = 'ticket_resolved';
    public const TYPE_MENTION = 'mention';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private NotificationRepository $notificationRepository,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private bool $emailEnabled = true,
        private string $fromEmail = 'noreply@ticketsystem.local'
    ) {
    }

    /**
     * Notifie les techniciens d'un nouveau ticket
     */
    public function notifyTechniciansNewTicket(Ticket $ticket): void
    {
        $technicians = $this->userRepository->findActiveTechnicians();

        foreach ($technicians as $technician) {
            $this->createNotification(
                $technician,
                'Nouveau ticket prioritaire',
                sprintf(
                    'Un nouveau ticket prioritaire a été créé : "%s" (Priorité: %s)',
                    $ticket->getTitle(),
                    $ticket->getPriority()
                ),
                self::TYPE_NEW_TICKET,
                $ticket
            );

            if ($this->emailEnabled) {
                $this->sendEmail(
                    $technician,
                    'Nouveau ticket prioritaire #' . $ticket->getId(),
                    $this->getEmailBodyForNewTicket($ticket, $technician)
                );
            }
        }

        $this->logger->info('Technicians notified of new ticket', [
            'ticket_id' => $ticket->getId(),
            'technicians_count' => count($technicians),
        ]);
    }

    /**
     * Notifie qu'un ticket a été assigné
     */
    public function notifyAssignment(Ticket $ticket, User $technician): void
    {
        // Notifier le technicien assigné
        $this->createNotification(
            $technician,
            'Ticket assigné',
            sprintf(
                'Le ticket #%d "%s" vous a été assigné',
                $ticket->getId(),
                $ticket->getTitle()
            ),
            self::TYPE_ASSIGNMENT,
            $ticket
        );

        if ($this->emailEnabled) {
            $this->sendEmail(
                $technician,
                'Nouveau ticket assigné #' . $ticket->getId(),
                $this->getEmailBodyForAssignment($ticket, $technician)
            );
        }

        // Notifier aussi le créateur du ticket
        if ($ticket->getCreator() !== $technician) {
            $this->createNotification(
                $ticket->getCreator(),
                'Ticket assigné',
                sprintf(
                    'Votre ticket #%d "%s" a été assigné à %s',
                    $ticket->getId(),
                    $ticket->getTitle(),
                    $technician->getFullName()
                ),
                self::TYPE_ASSIGNMENT,
                $ticket
            );
        }

        $this->logger->info('Assignment notification sent', [
            'ticket_id' => $ticket->getId(),
            'technician_id' => $technician->getId(),
        ]);
    }

    /**
     * Notifie un changement de statut
     */
    public function notifyStatusChange(Ticket $ticket): void
    {
        $status = $ticket->getStatus();
        
        // Notifier le créateur
        $this->createNotification(
            $ticket->getCreator(),
            'Changement de statut',
            sprintf(
                'Le statut de votre ticket #%d "%s" est maintenant : %s',
                $ticket->getId(),
                $ticket->getTitle(),
                $status
            ),
            self::TYPE_STATUS_CHANGE,
            $ticket
        );

        // Envoyer un email pour les statuts importants
        if (in_array($status, ['Résolu', 'Fermé']) && $this->emailEnabled) {
            $this->sendEmail(
                $ticket->getCreator(),
                'Mise à jour de votre ticket #' . $ticket->getId(),
                $this->getEmailBodyForStatusChange($ticket)
            );
        }

        // Notifier le technicien assigné si différent du créateur
        if ($ticket->getAssignedTo() && $ticket->getAssignedTo() !== $ticket->getCreator()) {
            $this->createNotification(
                $ticket->getAssignedTo(),
                'Changement de statut',
                sprintf(
                    'Le ticket #%d "%s" est maintenant : %s',
                    $ticket->getId(),
                    $ticket->getTitle(),
                    $status
                ),
                self::TYPE_STATUS_CHANGE,
                $ticket
            );
        }

        $this->logger->info('Status change notification sent', [
            'ticket_id' => $ticket->getId(),
            'new_status' => $status,
        ]);
    }

    /**
     * Notifie un nouveau commentaire
     */
    public function notifyNewComment(Comment $comment): void
    {
        $ticket = $comment->getTicket();
        $author = $comment->getAuthor();

        // Si c'est un commentaire interne, ne notifier que les techniciens et admins
        if ($comment->isInternal()) {
            $this->notifyInternalComment($comment);
            return;
        }

        // Liste des utilisateurs à notifier
        $usersToNotify = [];

        // Toujours notifier le créateur (sauf s'il est l'auteur)
        if ($ticket->getCreator() !== $author) {
            $usersToNotify[$ticket->getCreator()->getId()] = $ticket->getCreator();
        }

        // Notifier le technicien assigné (sauf s'il est l'auteur)
        if ($ticket->getAssignedTo() && $ticket->getAssignedTo() !== $author) {
            $usersToNotify[$ticket->getAssignedTo()->getId()] = $ticket->getAssignedTo();
        }

        // Notifier tous les participants à la conversation
        foreach ($ticket->getComments() as $existingComment) {
            $commentAuthor = $existingComment->getAuthor();
            if ($commentAuthor !== $author && !isset($usersToNotify[$commentAuthor->getId()])) {
                $usersToNotify[$commentAuthor->getId()] = $commentAuthor;
            }
        }

        // Envoyer les notifications
        foreach ($usersToNotify as $user) {
            $this->createNotification(
                $user,
                'Nouveau commentaire',
                sprintf(
                    '%s a ajouté un commentaire sur le ticket #%d "%s"',
                    $author->getFullName(),
                    $ticket->getId(),
                    $ticket->getTitle()
                ),
                self::TYPE_NEW_COMMENT,
                $ticket
            );

            // Email uniquement pour le créateur et le technicien assigné
            if ($this->emailEnabled && ($user === $ticket->getCreator() || $user === $ticket->getAssignedTo())) {
                $this->sendEmail(
                    $user,
                    'Nouveau commentaire sur le ticket #' . $ticket->getId(),
                    $this->getEmailBodyForNewComment($comment, $user)
                );
            }
        }

        $this->logger->info('Comment notification sent', [
            'ticket_id' => $ticket->getId(),
            'comment_id' => $comment->getId(),
            'recipients_count' => count($usersToNotify),
        ]);
    }

    /**
     * Notifie les techniciens d'un commentaire interne
     */
    private function notifyInternalComment(Comment $comment): void
    {
        $ticket = $comment->getTicket();
        $author = $comment->getAuthor();
        $technicians = $this->userRepository->findActiveTechnicians();

        foreach ($technicians as $technician) {
            if ($technician !== $author) {
                $this->createNotification(
                    $technician,
                    'Commentaire interne',
                    sprintf(
                        '%s a ajouté un commentaire interne sur le ticket #%d',
                        $author->getFullName(),
                        $ticket->getId()
                    ),
                    self::TYPE_NEW_COMMENT,
                    $ticket
                );
            }
        }
    }

    /**
     * Crée une notification interne
     */
    private function createNotification(
        User $user,
        string $title,
        string $message,
        string $type,
        ?Ticket $relatedTicket = null
    ): void {
        $notification = new Notification();
        $notification->setUser($user);
        $notification->setTitle($title);
        $notification->setMessage($message);
        $notification->setType($type);
        $notification->setRelatedTicket($relatedTicket);

        $this->entityManager->persist($notification);
        $this->entityManager->flush();
    }

    /**
     * Envoie un email
     */
    private function sendEmail(User $user, string $subject, string $body): void
    {
        try {
            $email = (new Email())
                ->from($this->fromEmail)
                ->to($user->getEmail())
                ->subject($subject)
                ->text($body);

            $this->mailer->send($email);

            $this->logger->info('Email sent successfully', [
                'to' => $user->getEmail(),
                'subject' => $subject,
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send email', [
                'to' => $user->getEmail(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Marque une notification comme lue
     */
    public function markAsRead(Notification $notification): void
    {
        $notification->setIsRead(true);
        $this->entityManager->flush();
    }

    /**
     * Marque toutes les notifications d'un utilisateur comme lues
     */
    public function markAllAsRead(User $user): void
    {
        $notifications = $this->entityManager
            ->getRepository(Notification::class)
            ->findBy(['user' => $user, 'isRead' => false]);

        foreach ($notifications as $notification) {
            $notification->setIsRead(true);
        }

        $this->entityManager->flush();
    }

    /**
     * Récupère les notifications non lues d'un utilisateur
     */
    public function getUnreadNotifications(User $user): array
    {
        return $this->entityManager
            ->getRepository(Notification::class)
            ->findBy(
                ['user' => $user, 'isRead' => false],
                ['createdAt' => 'DESC']
            );
    }

    /**
     * Compte les notifications non lues
     */
    public function countUnread(User $user): int
    {
        return $this->entityManager
            ->getRepository(Notification::class)
            ->count(['user' => $user, 'isRead' => false]);
    }

    /**
     * Supprime les anciennes notifications (nettoyage)
     */
    public function cleanOldNotifications(int $daysOld = 30): int
    {
        $date = new \DateTime("-{$daysOld} days");

        return $this->notificationRepository->deleteOldReadNotifications($daysOld);
    }

    // ==========================================
    // MÉTHODES PRIVÉES - Corps des emails
    // ==========================================

    /**
     * Corps d'email pour un nouveau ticket
     */
    private function getEmailBodyForNewTicket(Ticket $ticket, User $recipient): string
    {
        return sprintf(
            "Bonjour %s,\n\n" .
            "Un nouveau ticket prioritaire nécessite votre attention :\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n" .
            "Ticket #%d\n" .
            "Titre : %s\n" .
            "Priorité : %s\n" .
            "Catégorie : %s\n" .
            "Créé par : %s\n" .
            "Date : %s\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "Description :\n%s\n\n" .
            "Pour consulter et traiter ce ticket, connectez-vous au système.\n\n" .
            "Cordialement,\n" .
            "Système de Gestion des Tickets",
            $recipient->getFullName(),
            $ticket->getId(),
            $ticket->getTitle(),
            $ticket->getPriority(),
            $ticket->getCategory()->getName(),
            $ticket->getCreator()->getFullName(),
            $ticket->getCreatedAt()->format('d/m/Y H:i'),
            $ticket->getDescription()
        );
    }

    /**
     * Corps d'email pour une assignation
     */
    private function getEmailBodyForAssignment(Ticket $ticket, User $technician): string
    {
        return sprintf(
            "Bonjour %s,\n\n" .
            "Un ticket vous a été assigné :\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n" .
            "Ticket #%d : %s\n" .
            "Priorité : %s\n" .
            "Catégorie : %s\n" .
            "Créé par : %s\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "Veuillez prendre en charge ce ticket dès que possible.\n\n" .
            "Cordialement,\n" .
            "Système de Gestion des Tickets",
            $technician->getFullName(),
            $ticket->getId(),
            $ticket->getTitle(),
            $ticket->getPriority(),
            $ticket->getCategory()->getName(),
            $ticket->getCreator()->getFullName()
        );
    }

    /**
     * Corps d'email pour un changement de statut
     */
    private function getEmailBodyForStatusChange(Ticket $ticket): string
    {
        return sprintf(
            "Bonjour %s,\n\n" .
            "Le statut de votre ticket a été mis à jour :\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n" .
            "Ticket #%d : %s\n" .
            "Nouveau statut : %s\n" .
            "Priorité : %s\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "%s\n\n" .
            "Cordialement,\n" .
            "Système de Gestion des Tickets",
            $ticket->getCreator()->getFullName(),
            $ticket->getId(),
            $ticket->getTitle(),
            $ticket->getStatus(),
            $ticket->getPriority(),
            $ticket->getStatus() === 'Résolu' 
                ? 'Votre ticket a été résolu. Si le problème persiste, n\'hésitez pas à le rouvrir.'
                : 'Vous pouvez suivre l\'évolution de votre ticket dans le système.'
        );
    }

    /**
     * Corps d'email pour un nouveau commentaire
     */
    private function getEmailBodyForNewComment(Comment $comment, User $recipient): string
    {
        $ticket = $comment->getTicket();
        
        return sprintf(
            "Bonjour %s,\n\n" .
            "%s a ajouté un commentaire sur le ticket #%d :\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n" .
            "Ticket : %s\n" .
            "Auteur : %s\n" .
            "Date : %s\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "Commentaire :\n%s\n\n" .
            "Connectez-vous pour répondre.\n\n" .
            "Cordialement,\n" .
            "Système de Gestion des Tickets",
            $recipient->getFullName(),
            $comment->getAuthor()->getFullName(),
            $ticket->getId(),
            $ticket->getTitle(),
            $comment->getAuthor()->getFullName(),
            $comment->getCreatedAt()->format('d/m/Y H:i'),
            $comment->getContent()
        );
    }

    /**
     * Obtenir les statistiques des notifications
     */
    public function getNotificationStats(User $user = null): array
    {
        if ($user) {
            return [
                'total' => $this->notificationRepository->countByUser($user),
                'unread' => $this->notificationRepository->countUnreadByUser($user),
                'by_type' => $this->notificationRepository->countUnreadByTypeForUser($user),
            ];
        }

        // Stats globales
        $allNotifications = $this->entityManager
            ->getRepository(Notification::class)
            ->findAll();

        $unread = array_filter($allNotifications, fn($n) => !$n->isRead());

        return [
            'total' => count($allNotifications),
            'unread' => count($unread),
            'by_type' => $this->notificationRepository->getStatisticsByType(),
        ];
    }

    /**
     * Envoyer une notification de rappel pour les tickets en attente
     */
    public function sendStaleTicketReminders(int $daysStale = 7): int
    {
        $staleTickets = $this->entityManager
            ->getRepository(Ticket::class)
            ->findStale($daysStale);

        $count = 0;

        foreach ($staleTickets as $ticket) {
            if ($ticket->getAssignedTo()) {
                $this->createNotification(
                    $ticket->getAssignedTo(),
                    'Rappel : Ticket en attente',
                    sprintf(
                        'Le ticket #%d "%s" est en attente depuis plus de %d jours',
                        $ticket->getId(),
                        $ticket->getTitle(),
                        $daysStale
                    ),
                    'reminder',
                    $ticket
                );
                $count++;
            }
        }

        return $count;
    }

    /**
     * Notifier la résolution d'un ticket
     */
    public function notifyTicketResolved(Ticket $ticket): void
    {
        $this->createNotification(
            $ticket->getCreator(),
            'Ticket résolu',
            sprintf(
                'Votre ticket #%d "%s" a été marqué comme résolu',
                $ticket->getId(),
                $ticket->getTitle()
            ),
            self::TYPE_TICKET_RESOLVED,
            $ticket
        );

        if ($this->emailEnabled) {
            $this->sendEmail(
                $ticket->getCreator(),
                'Ticket résolu #' . $ticket->getId(),
                sprintf(
                    "Bonjour %s,\n\n" .
                    "Votre ticket #%d \"%s\" a été résolu.\n\n" .
                    "Si le problème persiste ou si vous n'êtes pas satisfait de la résolution, " .
                    "n'hésitez pas à rouvrir ce ticket ou à en créer un nouveau.\n\n" .
                    "Temps de résolution : %s heures\n\n" .
                    "Cordialement,\n" .
                    "Système de Gestion des Tickets",
                    $ticket->getCreator()->getFullName(),
                    $ticket->getId(),
                    $ticket->getTitle(),
                    $ticket->getResolutionTime() ?? 'N/A'
                )
            );
        }
    }

    /**
     * Notifier la fermeture d'un ticket
     */
    public function notifyTicketClosed(Ticket $ticket): void
    {
        $this->createNotification(
            $ticket->getCreator(),
            'Ticket fermé',
            sprintf(
                'Votre ticket #%d "%s" a été fermé',
                $ticket->getId(),
                $ticket->getTitle()
            ),
            self::TYPE_TICKET_CLOSED,
            $ticket
        );
    }
}