<?php

namespace App\Controller;

use App\Entity\Category;
use App\Form\CategoryType;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/category')]
#[IsGranted('ROLE_ADMIN')]
class CategoryController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CategoryRepository $categoryRepository
    ) {
    }

    /**
     * Liste toutes les catégories
     */
    #[Route('', name: 'category_index', methods: ['GET'])]
    public function index(): Response
    {
        $categories = $this->categoryRepository->findWithTicketCount();

        return $this->render('category/index.html.twig', [
            'categories' => $categories,
        ]);
    }

    /**
     * Crée une nouvelle catégorie
     */
    #[Route('/new', name: 'category_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($category);
            $this->entityManager->flush();

            $this->addFlash('success', 'Catégorie créée avec succès');

            return $this->redirectToRoute('category_index');
        }

        return $this->render('category/new.html.twig', [
            'category' => $category,
            'form' => $form,
        ]);
    }

    /**
     * Affiche les détails d'une catégorie
     */
    #[Route('/{id}', name: 'category_show', methods: ['GET'])]
    public function show(Category $category): Response
    {
        $tickets = $category->getTickets();

        // Statistiques de la catégorie
        $stats = [
            'total_tickets' => count($tickets),
            'open_tickets' => 0,
            'in_progress_tickets' => 0,
            'resolved_tickets' => 0,
            'closed_tickets' => 0,
        ];

        foreach ($tickets as $ticket) {
            match($ticket->getStatus()) {
                'Ouvert' => $stats['open_tickets']++,
                'En cours' => $stats['in_progress_tickets']++,
                'Résolu' => $stats['resolved_tickets']++,
                'Fermé' => $stats['closed_tickets']++,
                default => null,
            };
        }

        return $this->render('category/show.html.twig', [
            'category' => $category,
            'tickets' => $tickets,
            'stats' => $stats,
        ]);
    }

    /**
     * Édite une catégorie existante
     */
    #[Route('/{id}/edit', name: 'category_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Category $category): Response
    {
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', 'Catégorie mise à jour avec succès');

            return $this->redirectToRoute('category_index');
        }

        return $this->render('category/edit.html.twig', [
            'category' => $category,
            'form' => $form,
        ]);
    }

    /**
     * Supprime une catégorie
     */
    #[Route('/{id}/delete', name: 'category_delete', methods: ['POST'])]
    public function delete(Request $request, Category $category): Response
    {
        if ($this->isCsrfTokenValid('delete-' . $category->getId(), $request->request->get('_token'))) {
            // Vérifier si la catégorie a des tickets
            if (count($category->getTickets()) > 0) {
                $this->addFlash('warning', 'Impossible de supprimer une catégorie contenant des tickets');
            } else {
                $this->entityManager->remove($category);
                $this->entityManager->flush();

                $this->addFlash('success', 'Catégorie supprimée avec succès');
            }
        }

        return $this->redirectToRoute('category_index');
    }

    /**
     * Statistiques des catégories
     */
    #[Route('/statistics/overview', name: 'category_statistics', methods: ['GET'])]
    public function statistics(): Response
    {
        $statistics = $this->categoryRepository->getStatistics();

        return $this->render('category/statistics.html.twig', [
            'statistics' => $statistics,
        ]);
    }
}