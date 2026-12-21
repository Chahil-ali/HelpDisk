<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Event\TicketChanged;
use App\Exception\TicketActionRefused;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Saves a new ticket: author, priority, deadline, reference, first history line. */
final class TicketCreator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PriorityCalculator $priorities,
        private readonly SlaCalculator $sla,
        private readonly ReferenceGenerator $references,
        private readonly HistoryLogger $history,
        private readonly AutoAssigner $autoAssigner,
        private readonly LockFactory $lockFactory,
        private readonly EventDispatcherInterface $dispatcher,
        #[Autowire('%app.auto_assign_on_create%')] private readonly bool $autoAssignOnCreate,
    ) {
    }

    public function create(Ticket $ticket, User $author): void
    {
        $ticket->setCreatedBy($author);
        $ticket->setPriority($this->priorities->calculate($ticket->getImpact(), $ticket->getUrgency()));
        $ticket->setDueAt($this->sla->dueAt($ticket->getCreatedAt(), $ticket->getPriority()));
        $this->history->log($ticket, HistoryAction::CREATED, $author);

        // Two people may create a ticket at the same moment: the lock gives each one its own number
        $lock = $this->lockFactory->createLock('ticket-reference');
        $lock->acquire(true);
        try {
            $ticket->setReference($this->references->next($ticket->getCreatedAt()));
            $this->em->persist($ticket);
            $this->em->flush();
        } finally {
            $lock->release();
        }
        $this->dispatcher->dispatch(new TicketChanged($ticket, 'created'));

        if ($this->autoAssignOnCreate) {
            try {
                $this->autoAssigner->assign($ticket, null);
            } catch (TicketActionRefused) {
                // Nobody available: the ticket simply stays unassigned
            }
        }
    }
}
