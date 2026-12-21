<?php

namespace App\Form;

use App\Dto\TicketFilter;
use App\Entity\Category;
use App\Entity\Department;
use App\Entity\User;
use App\Enum\Priority;
use App\Enum\Status;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Filter bar. It is a GET form: the filters are in the URL, so a filtered list can be shared or bookmarked.
 *
 * @extends AbstractType<TicketFilter>
 */
final class TicketFilterType extends AbstractType
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('priority', EnumType::class, [
                'class' => Priority::class, 'label' => 'Priorité', 'required' => false, 'placeholder' => 'Toutes',
                'choice_label' => static fn (Priority $p) => $p->label(),
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class, 'label' => 'Catégorie', 'required' => false, 'placeholder' => 'Toutes',
            ]);

        if ($options['board']) {
            $builder->add('mine', CheckboxType::class, ['label' => 'Mes tickets', 'required' => false]);
        } else {
            $builder
                ->add('q', SearchType::class, ['label' => 'Recherche', 'required' => false, 'attr' => ['placeholder' => 'Référence, titre ou description']])
                ->add('status', EnumType::class, [
                    'class' => Status::class, 'label' => 'Statut', 'required' => false, 'placeholder' => 'Tous',
                    'choice_label' => static fn (Status $s) => $s->label(),
                ])
                ->add('technician', ChoiceType::class, [
                    'label' => 'Technicien', 'required' => false, 'placeholder' => 'Tous',
                    'choices' => $this->technicianChoices(),
                ])
                ->add('department', EntityType::class, [
                    'class' => Department::class, 'label' => 'Service', 'required' => false, 'placeholder' => 'Tous',
                ])
                ->add('from', DateType::class, ['label' => 'Créé à partir du', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
                ->add('to', DateType::class, ['label' => 'Créé jusqu\'au', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable']);
        }

        $builder->add('overdue', CheckboxType::class, ['label' => 'En retard seulement', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TicketFilter::class,
            'method' => 'GET',
            'csrf_protection' => false, // reading only, nothing to protect
            'allow_extra_fields' => true, // page, sort, direction
            'board' => false, // shorter version for the metro board
        ]);
        $resolver->setAllowedTypes('board', 'bool');
    }

    /** Short URLs: ?priority=4 instead of ?ticket_filter[priority]=4 */
    public function getBlockPrefix(): string
    {
        return '';
    }

    /** @return array<string, string> */
    private function technicianChoices(): array
    {
        $choices = ['Non assigné' => TicketFilter::UNASSIGNED];
        /** @var User $user */
        foreach ($this->users->techniciansQueryBuilder()->getQuery()->getResult() as $user) {
            $choices[$user->getFullName()] = (string) $user->getId();
        }

        return $choices;
    }
}
