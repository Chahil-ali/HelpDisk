<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\TicketHistory;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Event\TicketChanged;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class TicketCommenter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HistoryLogger $history,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function add(Ticket $ticket, Comment $comment, User $author): void
    {
        $ticket->addComment($comment->setAuthor($author));
        $this->history->log($ticket, HistoryAction::COMMENTED, $author, null, $comment->isInternal() ? TicketHistory::INTERNAL_NOTE : null);

        $this->em->flush();
        $this->dispatcher->dispatch(new TicketChanged($ticket, 'comment'));
    }
}
