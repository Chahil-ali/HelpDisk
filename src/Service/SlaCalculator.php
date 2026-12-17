<?php

namespace App\Service;

use App\Enum\Priority;

/** Deadline of a ticket = creation date + hours allowed by its priority. */
final class SlaCalculator
{
    public function dueAt(\DateTimeImmutable $createdAt, Priority $priority): \DateTimeImmutable
    {
        return $createdAt->modify(\sprintf('+%d hours', $priority->slaHours()));
    }
}
