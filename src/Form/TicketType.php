<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Ticket;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bundle\SecurityBundle\Security;


class TicketType extends AbstractType
{
    public function __construct(private ?Security $security = null)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre du ticket',
                'attr' => [
                    'placeholder' => 'Décrivez brièvement votre problème',
                    'class' => 'form-control',
                    'maxlength' => 255,
                ],
                'help' => 'Soyez clair et concis (max 255 caractères)',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description détaillée',
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'Décrivez votre problème en détail : contexte, étapes pour reproduire, impact...',
                    'class' => 'form-control',
                ],
                'help' => 'Plus vous donnez de détails, plus vite nous pourrons vous aider',
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'name',
                'label' => 'Catégorie',
                'placeholder' => '-- Sélectionnez une catégorie --',
                'attr' => ['class' => 'form-select'],
                'help' => 'Choisissez la catégorie la plus appropriée',
            ])
            ->add('priority', ChoiceType::class, [
                'label' => 'Priorité',
                'choices' => [
                    'Basse (Non urgent)' => Ticket::PRIORITY_LOW,
                    'Moyenne (Standard)' => Ticket::PRIORITY_MEDIUM,
                    'Haute (Important)' => Ticket::PRIORITY_HIGH,
                    'Critique (Bloquant)' => Ticket::PRIORITY_CRITICAL,
                ],
                'placeholder' => '-- Sélectionnez une priorité --',
                'attr' => ['class' => 'form-select'],
                'help' => 'Critique : système bloqué | Haute : impact majeur | Moyenne : problème standard | Basse : amélioration',
                'required' => false,
            ]);

        // Champs supplémentaires pour les techniciens et admins
        if ($this->security && $this->security->isGranted('ROLE_TECHNICIAN')) {
            $builder
                ->add('status', ChoiceType::class, [
                    'label' => 'Statut',
                    'choices' => [
                        'Ouvert' => Ticket::STATUS_OPEN,
                        'En cours' => Ticket::STATUS_IN_PROGRESS,
                        'Résolu' => Ticket::STATUS_RESOLVED,
                        'Fermé' => Ticket::STATUS_CLOSED,
                    ],
                    'attr' => ['class' => 'form-select'],
                ])
                ->add('assignedTo', EntityType::class, [
                    'class' => User::class,
                    'choice_label' => function (User $user) {
                        return sprintf('%s %s (%s)', $user->getFirstName(), $user->getLastName(), $user->getEmail());
                    },
                    'label' => 'Assigner à',
                    'placeholder' => '-- Non assigné --',
                    'required' => false,
                    'query_builder' => function ($er) {
                        return $er->createQueryBuilder('u')
                            ->where('u.roles LIKE :role')
                            ->andWhere('u.isActive = :active')
                            ->setParameter('role', '%"ROLE_TECHNICIAN"%')
                            ->setParameter('active', true)
                            ->orderBy('u.lastName', 'ASC')
                            ->addOrderBy('u.firstName', 'ASC');
                    },
                    'attr' => ['class' => 'form-select'],
                    'help' => 'Laissez vide pour une assignation automatique',
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Ticket::class,
            'attr' => ['novalidate' => 'novalidate'], // Validation HTML5
        ]);
    }
}