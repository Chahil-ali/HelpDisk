<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Event\TicketChanged;
use App\Exception\CommentRequired;
use App\Exception\TicketActionRefused;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** The only door to change the status of a ticket. */
final class TicketTransitioner
{
    public function __construct(
        #[Target('ticket')] private readonly WorkflowInterface $workflow,
        private readonly EntityManagerInterface $em,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @throws CommentRequired     when the transition needs an explanation and none was given
     * @throws TicketActionRefused when the rules do not allow the transition
     */
    public function apply(Ticket $ticket, string $name, User $actor, ?string $comment = null): void
    {
        $this->check($ticket, $name);

        $comment = trim((string) $comment);
        if ('' === $comment && $this->metadata($name, 'requires_comment')) {
            throw new CommentRequired($this->label($name));
        }

        // The subscriber reads the actor from the context to write the history
        $this->workflow->apply($ticket, $name, ['actor' => $actor]);
        if ('' !== $comment) {
            $ticket->addComment((new Comment())->setAuthor($actor)->setContent(mb_substr($comment, 0, 3000)));
        }

        $this->em->flush();
        $this->dispatcher->dispatch(new TicketChanged($ticket, 'status'));
    }

    /** @throws TicketActionRefused with the reason, in French */
    public function check(Ticket $ticket, string $name): void
    {
        $label = $this->label($name); // also refuses a transition that does not exist
        foreach ($this->workflow->buildTransitionBlockerList($ticket, $name) as $blocker) {
            throw new TicketActionRefused(TransitionBlocker::BLOCKED_BY_MARKING === $blocker->getCode()
                ? \sprintf('« %s » est impossible : le ticket est au statut « %s ».', $label, $ticket->getStatus()->label())
                : $blocker->getMessage());
        }
    }

    public function label(string $name): string
    {
        return $this->metadata($name, 'label') ?? $name;
    }

    public function metadata(string $name, string $key): mixed
    {
        foreach ($this->workflow->getDefinition()->getTransitions() as $transition) {
            if ($transition->getName() === $name) {
                return $this->workflow->getMetadataStore()->getTransitionMetadata($transition)[$key] ?? null;
            }
        }

        throw new TicketActionRefused('Cette action n\'existe pas.');
    }

    /**
     * Map used by the metro board to find the transition between two stations:
     * ['NOUVEAU' => ['EN_COURS' => 'start'], …].
     *
     * @return array<string, array<string, string>>
     */
    public function map(): array
    {
        $map = [];
        foreach ($this->workflow->getDefinition()->getTransitions() as $transition) {
            $map[$transition->getFroms()[0]][$transition->getTos()[0]] = $transition->getName();
        }

        return $map;
    }
}
