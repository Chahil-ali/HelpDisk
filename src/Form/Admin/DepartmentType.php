<?php

namespace App\Form\Admin;

use App\Entity\Department;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Department> */
final class DepartmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('floor', IntegerType::class, ['label' => 'Étage', 'help' => '0 = rez-de-chaussée. Un seul service par étage.', 'attr' => ['min' => 0, 'max' => 20]])
            ->add('desks', IntegerType::class, ['label' => 'Nombre de bureaux', 'help' => 'De 1 à 24. Ils apparaissent dans le bâtiment 3D.', 'attr' => ['min' => 1, 'max' => 24]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Department::class]);
    }
}
