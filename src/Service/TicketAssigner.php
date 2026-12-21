<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Event\TicketChanged;
use App\Exception\TicketActionRefused;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Gives a ticket to a technician and logs it. Used by manual, self and automatic assignment. */
final class TicketAssigner
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HistoryLogger $history,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /** @param string|null $explanation replaces the technician's name in the history (automatic assignment) */
    public function assign(Ticket $ticket, User $technician, ?User $actor, ?string $explanation = null): void
    {
        if (!$technician->isTechnician() || !$technician->isActive()) {
            throw new TicketActionRefused('Un ticket ne peut être assigné qu\'à un technicien actif.');
        }
        if (!$ticket->getStatus()->isOpen()) {
            throw new TicketActionRefused('Ce ticket est déjà résolu ou fermé.');
        }
        $previous = $ticket->getAssignedTo();
        if ($previous === $technician) {
            throw new TicketActionRefused(\sprintf('Ce ticket est déjà assigné à %s.', $technician->getFullName()));
        }

        $ticket->setAssignedTo($technician);
        $technician->setLastAssignedAt(new \DateTimeImmutable());
        $this->history->log($ticket, HistoryAction::ASSIGNED, $actor, $previous?->getFullName(), $explanation ?? $technician->getFullName());

        $this->em->flush();
        $this->dispatcher->dispatch(new TicketChanged($ticket, 'assigned'));
    }
}
