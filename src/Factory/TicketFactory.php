<?php

namespace App\Factory;

use App\Entity\Ticket;
use App\Service\PriorityCalculator;
use App\Service\ReferenceGenerator;
use App\Service\SlaCalculator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Ticket> */
final class TicketFactory extends PersistentObjectFactory
{
    private static int $number = 1;

    public function __construct(
        private readonly PriorityCalculator $priorities,
        private readonly SlaCalculator $sla,
    ) {
    }

    public static function class(): string
    {
        return Ticket::class;
    }

    protected function defaults(): array
    {
        return [
            'reference' => ReferenceGenerator::format(2000, self::$number++),
            'title' => 'L\'imprimante ne répond plus',
            'description' => 'Elle affiche une erreur depuis ce matin.',
            'impact' => 1,
            'urgency' => 1,
            'deskNumber' => 1,
            'category' => CategoryFactory::new(),
            'department' => DepartmentFactory::new(),
            'createdBy' => UserFactory::new(),
        ];
    }

    /** Priority and deadline always follow the real business rules, even in demo data. */
    protected function initialize(): static
    {
        return $this->afterInstantiate(function (Ticket $ticket): void {
            $ticket->setPriority($this->priorities->calculate($ticket->getImpact(), $ticket->getUrgency()));
            $ticket->setDueAt($this->sla->dueAt($ticket->getCreatedAt(), $ticket->getPriority()));
        });
    }
}
