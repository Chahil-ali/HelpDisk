<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Enum\Priority;
use App\Event\TicketChanged;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Changes the priority of an existing ticket. The deadline always follows. */
final class PriorityManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PriorityCalculator $calculator,
        private readonly SlaCalculator $sla,
        private readonly HistoryLogger $history,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /** The manager imposes a priority, or null to go back to the calculated one. */
    public function override(Ticket $ticket, ?Priority $priority, User $actor): void
    {
        $ticket->setPriorityOverridden(null !== $priority);
        $this->change($ticket, $priority ?? $this->calculated($ticket), $actor, null !== $priority ? 'choix du responsable' : 'calcul automatique');
    }

    /** After an edit of impact or urgency. A priority imposed by the manager is kept. */
    public function refresh(Ticket $ticket, User $actor): void
    {
        $this->change($ticket, $ticket->isPriorityOverridden() ? $ticket->getPriority() : $this->calculated($ticket), $actor, 'calcul automatique');
    }

    public function calculated(Ticket $ticket): Priority
    {
        return $this->calculator->calculate($ticket->getImpact(), $ticket->getUrgency());
    }

    private function change(Ticket $ticket, Priority $new, User $actor, string $reason): void
    {
        $old = $ticket->getPriority();
        if ($old !== $new) {
            $ticket->setPriority($new);
            $ticket->setDueAt($this->sla->dueAt($ticket->getCreatedAt(), $new));
            $this->history->log($ticket, HistoryAction::PRIORITY_CHANGED, $actor, $old->label(), \sprintf('%s (%s)', $new->label(), $reason));
        }

        $this->em->flush();
        $this->dispatcher->dispatch(new TicketChanged($ticket, 'priority'));
    }
}
