<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/notification')]
#[IsGranted('ROLE_USER')]
class NotificationController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private NotificationRepository $notificationRepository
    ) {
    }

    /**
     * Liste toutes les notifications de l'utilisateur
     */
    #[Route('', name: 'notification_index', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();

        $notifications = $this->notificationRepository->findByUser($user);
        $unreadCount = $this->notificationRepository->countUnreadByUser($user);

        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications,
            'unread_count' => $unreadCount,
        ]);
    }

    /**
     * Récupère les notifications non lues (AJAX)
     */
    #[Route('/unread', name: 'notification_unread', methods: ['GET'])]
    public function unread(): JsonResponse
    {
        $user = $this->getUser();

        $notifications = $this->notificationRepository->findUnreadByUser($user);
        $unreadCount = $this->notificationRepository->countUnreadByUser($user);

        $data = [];
        foreach ($notifications as $notification) {
            $data[] = [
                'id' => $notification->getId(),
                'title' => $notification->getTitle(),
                'message' => $notification->getMessage(),
                'type' => $notification->getType(),
                'created_at' => $notification->getCreatedAt()->format('Y-m-d H:i:s'),
                'ticket_id' => $notification->getRelatedTicket()?->getId(),
            ];
        }

        return $this->json([
            'notifications' => $data,
            'count' => $unreadCount,
        ]);
    }

    /**
     * Marque une notification comme lue
     */
    #[Route('/{id}/read', name: 'notification_mark_read', methods: ['POST'])]
    public function markAsRead(Notification $notification): Response
    {
        // Vérifier que la notification appartient à l'utilisateur
        if ($notification->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $notification->setIsRead(true);
        $this->entityManager->flush();

        // Si c'est une requête AJAX
        if ($this->isAjaxRequest()) {
            return $this->json(['success' => true]);
        }

        $this->addFlash('success', 'Notification marquée comme lue');

        return $this->redirectToRoute('notification_index');
    }

    /**
     * Marque toutes les notifications comme lues
     */
    #[Route('/mark-all-read', name: 'notification_mark_all_read', methods: ['POST'])]
    public function markAllAsRead(): Response
    {
        $user = $this->getUser();

        $count = $this->notificationRepository->markAllAsReadForUser($user);

        // Si c'est une requête AJAX
        if ($this->isAjaxRequest()) {
            return $this->json([
                'success' => true,
                'count' => $count,
            ]);
        }

        $this->addFlash('success', sprintf('%d notification(s) marquée(s) comme lue(s)', $count));

        return $this->redirectToRoute('notification_index');
    }

    /**
     * Supprime une notification
     */
    #[Route('/{id}/delete', name: 'notification_delete', methods: ['POST'])]
    public function delete(Request $request, Notification $notification): Response
    {
        // Vérifier que la notification appartient à l'utilisateur
        if ($notification->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete-' . $notification->getId(), $request->request->get('_token'))) {
            $this->entityManager->remove($notification);
            $this->entityManager->flush();

            // Si c'est une requête AJAX
            if ($this->isAjaxRequest()) {
                return $this->json(['success' => true]);
            }

            $this->addFlash('success', 'Notification supprimée');
        }

        return $this->redirectToRoute('notification_index');
    }

    /**
     * Supprime toutes les notifications lues
     */
    #[Route('/delete-read', name: 'notification_delete_read', methods: ['POST'])]
    public function deleteRead(Request $request): Response
    {
        if ($this->isCsrfTokenValid('delete-read', $request->request->get('_token'))) {
            $user = $this->getUser();
            $readNotifications = $this->notificationRepository->findReadByUser($user);

            $count = 0;
            foreach ($readNotifications as $notification) {
                $this->entityManager->remove($notification);
                $count++;
            }

            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%d notification(s) supprimée(s)', $count));
        }

        return $this->redirectToRoute('notification_index');
    }

    /**
     * Compte des notifications non lues (pour le badge)
     */
    #[Route('/count', name: 'notification_count', methods: ['GET'])]
    public function count(): JsonResponse
    {
        $user = $this->getUser();
        $count = $this->notificationRepository->countUnreadByUser($user);

        return $this->json(['count' => $count]);
    }

    /**
     * Récupère les notifications récentes (pour dropdown)
     */
    #[Route('/recent', name: 'notification_recent', methods: ['GET'])]
    public function recent(): JsonResponse
    {
        $user = $this->getUser();
        $notifications = $this->notificationRepository->findRecentByUser($user, 5);

        $data = [];
        foreach ($notifications as $notification) {
            $data[] = [
                'id' => $notification->getId(),
                'title' => $notification->getTitle(),
                'message' => substr($notification->getMessage(), 0, 100) . '...',
                'is_read' => $notification->isRead(),
                'type' => $notification->getType(),
                'created_at' => $notification->getCreatedAt()->format('Y-m-d H:i:s'),
                'ticket_id' => $notification->getRelatedTicket()?->getId(),
            ];
        }

        return $this->json($data);
    }

    /**
     * Vérifie si c'est une requête AJAX
     */
    private function isAjaxRequest(): bool
    {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH']) 
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
}