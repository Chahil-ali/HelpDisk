<?php

namespace App\Form;

use App\Entity\Comment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Comment> */
final class CommentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => 'Votre message',
            'attr' => ['rows' => 2, 'placeholder' => 'Écrire un message…'],
        ]);

        // Employees do not even receive the field, so they cannot send it
        if ($options['allow_internal']) {
            $builder->add('isInternal', CheckboxType::class, ['label' => 'Note interne (invisible pour l\'employé)', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Comment::class, 'allow_internal' => false]);
        $resolver->setAllowedTypes('allow_internal', 'bool');
    }
}
