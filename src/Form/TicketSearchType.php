<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Ticket;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TicketSearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('query', SearchType::class, [
                'label' => 'Recherche',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Rechercher un ticket...',
                    'class' => 'form-control',
                ],
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Statut',
                'required' => false,
                'choices' => [
                    'Ouvert' => Ticket::STATUS_OPEN,
                    'En cours' => Ticket::STATUS_IN_PROGRESS,
                    'Résolu' => Ticket::STATUS_RESOLVED,
                    'Fermé' => Ticket::STATUS_CLOSED,
                ],
                'placeholder' => 'Tous les statuts',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('priority', ChoiceType::class, [
                'label' => 'Priorité',
                'required' => false,
                'choices' => [
                    'Basse' => Ticket::PRIORITY_LOW,
                    'Moyenne' => Ticket::PRIORITY_MEDIUM,
                    'Haute' => Ticket::PRIORITY_HIGH,
                    'Critique' => Ticket::PRIORITY_CRITICAL,
                ],
                'placeholder' => 'Toutes les priorités',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'name',
                'label' => 'Catégorie',
                'required' => false,
                'placeholder' => 'Toutes les catégories',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('dateFrom', DateType::class, [
                'label' => 'Date de début',
                'required' => false,
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('dateTo', DateType::class, [
                'label' => 'Date de fin',
                'required' => false,
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }
}