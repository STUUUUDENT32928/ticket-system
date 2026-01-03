<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/user')]
#[IsGranted('ROLE_ADMIN')]
class UserController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    /**
     * Liste tous les utilisateurs
     */
    #[Route('', name: 'user_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $search = $request->query->get('q');

        if ($search) {
            $users = $this->userRepository->search($search);
        } else {
            $users = $this->userRepository->findBy(
                [],
                ['lastName' => 'ASC', 'firstName' => 'ASC']
            );
        }

        return $this->render('user/index.html.twig', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    /**
     * Crée un nouvel utilisateur
     */
    #[Route('/new', name: 'user_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user, ['is_new' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Hasher le mot de passe
            $plainPassword = $form->get('plainPassword')->getData();
            if ($plainPassword) {
                $hashedPassword = $this->passwordHasher->hashPassword($user, $plainPassword);
                $user->setPassword($hashedPassword);
            }

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->addFlash('success', 'Utilisateur créé avec succès');

            return $this->redirectToRoute('user_index');
        }

        return $this->render('user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    /**
     * Affiche les détails d'un utilisateur
     */
    #[Route('/{id}', name: 'user_show', methods: ['GET'])]
    public function show(User $user): Response
    {
        // Statistiques de l'utilisateur
        $stats = [
            'created_tickets' => count($user->getCreatedTickets()),
            'assigned_tickets' => count($user->getAssignedTickets()),
            'comments' => count($user->getComments()),
        ];

        return $this->render('user/show.html.twig', [
            'user' => $user,
            'stats' => $stats,
        ]);
    }

    /**
     * Édite un utilisateur existant
     */
    #[Route('/{id}/edit', name: 'user_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user): Response
    {
        $form = $this->createForm(UserType::class, $user, ['is_new' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', 'Utilisateur mis à jour avec succès');

            return $this->redirectToRoute('user_index');
        }

        return $this->render('user/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    /**
     * Change le mot de passe d'un utilisateur
     */
    #[Route('/{id}/change-password', name: 'user_change_password', methods: ['GET', 'POST'])]
    public function changePassword(Request $request, User $user): Response
    {
        if ($request->isMethod('POST')) {
            $newPassword = $request->request->get('new_password');
            $confirmPassword = $request->request->get('confirm_password');

            if (!$newPassword || strlen($newPassword) < 6) {
                $this->addFlash('error', 'Le mot de passe doit contenir au moins 6 caractères');
            } elseif ($newPassword !== $confirmPassword) {
                $this->addFlash('error', 'Les mots de passe ne correspondent pas');
            } else {
                $hashedPassword = $this->passwordHasher->hashPassword($user, $newPassword);
                $user->setPassword($hashedPassword);
                $this->entityManager->flush();

                $this->addFlash('success', 'Mot de passe modifié avec succès');

                return $this->redirectToRoute('user_show', ['id' => $user->getId()]);
            }
        }

        return $this->render('user/change_password.html.twig', [
            'user' => $user,
        ]);
    }

    /**
     * Active/Désactive un utilisateur
     */
    #[Route('/{id}/toggle-active', name: 'user_toggle_active', methods: ['POST'])]
    public function toggleActive(Request $request, User $user): Response
    {
        if ($this->isCsrfTokenValid('toggle-active-' . $user->getId(), $request->request->get('_token'))) {
            $user->setIsActive(!$user->isActive());
            $this->entityManager->flush();

            $status = $user->isActive() ? 'activé' : 'désactivé';
            $this->addFlash('success', sprintf('Utilisateur %s avec succès', $status));
        }

        return $this->redirectToRoute('user_index');
    }

    /**
     * Supprime un utilisateur
     */
    #[Route('/{id}/delete', name: 'user_delete', methods: ['POST'])]
    public function delete(Request $request, User $user): Response
    {
        // Empêcher la suppression de son propre compte
        if ($user === $this->getUser()) {
            $this->addFlash('error', 'Vous ne pouvez pas supprimer votre propre compte');
            return $this->redirectToRoute('user_index');
        }

        if ($this->isCsrfTokenValid('delete-' . $user->getId(), $request->request->get('_token'))) {
            // Vérifier si l'utilisateur a des tickets
            if (count($user->getCreatedTickets()) > 0 || count($user->getAssignedTickets()) > 0) {
                $this->addFlash('warning', 'Impossible de supprimer un utilisateur avec des tickets associés');
            } else {
                $this->entityManager->remove($user);
                $this->entityManager->flush();

                $this->addFlash('success', 'Utilisateur supprimé avec succès');
            }
        }

        return $this->redirectToRoute('user_index');
    }

    /**
     * Liste des techniciens
     */
    #[Route('/role/technicians', name: 'user_technicians', methods: ['GET'])]
    public function technicians(): Response
    {
        $technicians = $this->userRepository->findActiveTechnicians();

        // Ajouter les statistiques pour chaque technicien
        $technicianStats = [];
        foreach ($technicians as $technician) {
            $technicianStats[$technician->getId()] = [
                'total_tickets' => count($technician->getAssignedTickets()),
                'open_tickets' => $this->entityManager
                    ->getRepository(\App\Entity\Ticket::class)
                    ->count([
                        'assignedTo' => $technician,
                        'status' => 'Ouvert'
                    ]),
            ];
        }

        return $this->render('user/technicians.html.twig', [
            'technicians' => $technicians,
            'stats' => $technicianStats,
        ]);
    }
}