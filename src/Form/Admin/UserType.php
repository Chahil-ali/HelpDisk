<?php

namespace App\Form\Admin;

use App\Entity\Category;
use App\Entity\Department;
use App\Entity\User;
use App\Repository\DepartmentRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<User> */
final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isNew = null === $builder->getData()?->getId();
        // Managers cannot remove their own rights by mistake
        $isSelf = $options['is_self'];

        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail'])
            ->add('plainPassword', PasswordType::class, [
                'label' => $isNew ? 'Mot de passe' : 'Nouveau mot de passe',
                'help' => $isNew ? '8 caractères au minimum.' : 'Laissez vide pour garder le mot de passe actuel.',
                'mapped' => false,
                'required' => $isNew,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [
                    ...($isNew ? [new Assert\NotBlank(message: 'Choisissez un mot de passe.')] : []),
                    new Assert\Length(min: 8, max: 4096, minMessage: 'Le mot de passe doit avoir au moins {{ limit }} caractères.'),
                ],
            ])
            ->add('department', EntityType::class, [
                'class' => Department::class,
                'label' => 'Service',
                'placeholder' => 'Aucun',
                'required' => false,
                'query_builder' => static fn (DepartmentRepository $r) => $r->createQueryBuilder('d')->orderBy('d.floor'),
            ])
            ->add('mainRole', ChoiceType::class, [
                'label' => 'Rôle',
                'choices' => ['Employé' => User::ROLE_USER, 'Technicien' => User::ROLE_TECH, 'Responsable' => User::ROLE_ADMIN],
                'disabled' => $isSelf,
                'help' => $isSelf ? 'Vous ne pouvez pas changer votre propre rôle.' : null,
            ])
            ->add('avatarColor', ColorType::class, ['label' => 'Couleur', 'help' => 'Sa ligne de métro et son personnage en 3D.'])
            ->add('specialties', EntityType::class, [
                'class' => Category::class,
                'label' => 'Spécialités',
                'choice_label' => static fn (Category $c) => $c->getIcon().' '.$c->getName(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
            ])
            ->add('isAvailable', CheckboxType::class, ['label' => 'Présent', 'required' => false, 'help' => 'Un technicien absent ne reçoit plus de ticket automatiquement.'])
            ->add('isActive', CheckboxType::class, ['label' => 'Compte actif', 'required' => false, 'disabled' => $isSelf, 'help' => 'Un compte désactivé ne peut plus se connecter.']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'is_self' => false]);
        $resolver->setAllowedTypes('is_self', 'bool');
    }
}
