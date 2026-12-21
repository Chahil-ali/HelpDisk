<?php

namespace App\Event;

use App\Entity\Ticket;

/** Sent after every saved change (creation, assignment, status, comment, priority). */
final readonly class TicketChanged
{
    public function __construct(public Ticket $ticket, public string $type)
    {
    }
}
