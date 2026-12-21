<?php

namespace App\EventSubscriber;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Enum\Status;
use App\Security\TicketVoter;
use App\Service\HistoryLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Rules around the "ticket" workflow:
 * - guard: may this person make this transition now?
 * - completed: side effects (dates, history line).
 */
final class TicketWorkflowSubscriber implements EventSubscriberInterface
{
    public const BLOCKED_BY_ROLE = 'role';
    public const BLOCKED_UNASSIGNED = 'unassigned';

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly HistoryLogger $history,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.ticket.guard' => 'guard',
            'workflow.ticket.completed' => 'completed',
        ];
    }

    public function guard(GuardEvent $event): void
    {
        /** @var Ticket $ticket */
        $ticket = $event->getSubject();
        $name = $event->getTransition()->getName();

        // close and reopen belong to the person who asked for help, the rest to the technicians
        $isConfirmation = \in_array($name, ['close', 'reopen'], true);
        if (!$this->authorizationChecker->isGranted($isConfirmation ? TicketVoter::CONFIRM : TicketVoter::TRANSITION, $ticket)) {
            $event->addTransitionBlocker(new TransitionBlocker(
                $isConfirmation
                    ? 'Seuls la personne qui a créé le ticket et le responsable peuvent le fermer ou le rouvrir.'
                    : 'Seuls le technicien assigné et le responsable peuvent faire avancer ce ticket.',
                self::BLOCKED_BY_ROLE,
            ));

            return;
        }

        if ('start' === $name && null === $ticket->getAssignedTo()) {
            $event->addTransitionBlocker(new TransitionBlocker(
                'Ce ticket doit d\'abord être assigné à un technicien.',
                self::BLOCKED_UNASSIGNED,
            ));
        }
    }

    public function completed(CompletedEvent $event): void
    {
        /** @var Ticket $ticket */
        $ticket = $event->getSubject();
        $now = new \DateTimeImmutable();

        match ($event->getTransition()->getName()) {
            'start' => $ticket->setFirstResponseAt($ticket->getFirstResponseAt() ?? $now),
            'resolve' => $ticket->setResolvedAt($now),
            'reopen' => $ticket->setResolvedAt(null),
            'close' => $ticket->setClosedAt($now),
            default => null,
        };

        $actor = $event->getContext()['actor'] ?? null;
        $this->history->log(
            $ticket,
            HistoryAction::STATUS_CHANGED,
            $actor instanceof User ? $actor : null,
            Status::from($event->getTransition()->getFroms()[0])->label(),
            $ticket->getStatus()->label(),
        );
    }
}
