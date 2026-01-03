<?php

namespace App\Form;

use App\Entity\Comment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Bundle\SecurityBundle\Security;


class CommentType extends AbstractType
{
    public function __construct(private ?Security $security = null)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('content', TextareaType::class, [
                'label' => 'Votre commentaire',
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'Ajoutez votre commentaire, posez une question ou proposez une solution...',
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new NotBlank([
                        'message' => 'Le commentaire ne peut pas être vide',
                    ]),
                    new Length([
                        'min' => 3,
                        'max' => 5000,
                        'minMessage' => 'Le commentaire doit contenir au moins {{ limit }} caractères',
                        'maxMessage' => 'Le commentaire ne peut pas dépasser {{ limit }} caractères',
                    ]),
                ],
            ]);

        // Les techniciens peuvent marquer un commentaire comme interne
        if ($this->security && $this->security->isGranted('ROLE_TECHNICIAN')) {
            $builder->add('isInternal', CheckboxType::class, [
                'label' => 'Commentaire interne (visible uniquement par les techniciens et admins)',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
                'help' => 'Cochez cette case pour rendre ce commentaire visible uniquement par l\'équipe technique',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Comment::class,
        ]);
    }
}