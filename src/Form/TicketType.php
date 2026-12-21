<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Department;
use App\Entity\Ticket;
use App\Repository\DepartmentRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Ticket> */
final class TicketType extends AbstractType
{
    public const IMPACT = ['Une personne' => 1, 'Un service' => 2, 'Toute l\'entreprise' => 3];
    public const URGENCY = ['Peut attendre' => 1, 'Gênant' => 2, 'Bloquant' => 3];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Que se passe-t-il ?',
                'attr' => ['placeholder' => 'Ex. : l\'imprimante du 2e étage n\'imprime plus', 'maxlength' => 120],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'label' => 'Type de problème',
                'expanded' => true,
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('c')->orderBy('c.id'),
                'choice_attr' => static fn (Category $c) => ['data-label' => $c->getName(), 'data-icon' => $c->getIcon()],
            ])
            ->add('department', EntityType::class, [
                'class' => Department::class,
                'label' => 'Service',
                'placeholder' => 'Choisir un service',
                'query_builder' => static fn (DepartmentRepository $r) => $r->createQueryBuilder('d')->orderBy('d.floor'),
                // The live preview reads the number of desks from here
                'choice_attr' => static fn (Department $d) => ['data-desks' => $d->getDesks()],
            ])
            ->add('deskNumber', IntegerType::class, [
                'label' => 'Numéro du bureau',
                'attr' => ['min' => 1, 'max' => 24],
            ])
            ->add('impact', ChoiceType::class, [
                'label' => 'Qui est touché ?',
                'choices' => self::IMPACT,
                'expanded' => true,
                'choice_attr' => static fn (int $v) => ['data-help' => [1 => 'Moi ou un collègue', 2 => 'Toute une équipe', 3 => 'Tous les étages'][$v]],
            ])
            ->add('urgency', ChoiceType::class, [
                'label' => 'À quel point est-ce urgent ?',
                'choices' => self::URGENCY,
                'expanded' => true,
                'choice_attr' => static fn (int $v) => ['data-help' => [1 => 'Je peux travailler normalement', 2 => 'Je travaille, mais moins bien', 3 => 'Je ne peux plus travailler'][$v]],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Décrivez le problème',
                'help' => 'Message d\'erreur, depuis quand, ce que vous avez déjà essayé.',
                'attr' => ['rows' => 5],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Ticket::class]);
    }
}
