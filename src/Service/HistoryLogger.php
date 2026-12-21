<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\TicketHistory;
use App\Entity\User;
use App\Enum\HistoryAction;

/** Adds lines to the activity log of a ticket. The caller flushes. */
final class HistoryLogger
{
    public function log(Ticket $ticket, HistoryAction $action, ?User $actor, ?string $old = null, ?string $new = null): void
    {
        $ticket->addHistory(new TicketHistory($action, $actor, $old, $new));
    }
}
