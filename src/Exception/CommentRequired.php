<?php

namespace App\Exception;

/** The transition is allowed, but only with an explanation. */
final class CommentRequired extends TicketActionRefused
{
    public function __construct(string $transitionLabel)
    {
        parent::__construct(\sprintf('« %s » demande un commentaire.', $transitionLabel));
    }
}
