<?php

namespace App\Service;

use App\Repository\TicketRepository;

/** Gives the next free reference: HD-2026-0001, HD-2026-0002… The counter restarts each year. */
final class ReferenceGenerator
{
    public function __construct(private readonly TicketRepository $tickets)
    {
    }

    public function next(\DateTimeImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $last = $this->tickets->findLastReference($year);
        $number = null === $last ? 1 : 1 + (int) substr($last, strrpos($last, '-') + 1);

        return self::format($year, $number);
    }

    public static function format(int $year, int $number): string
    {
        return \sprintf('HD-%d-%04d', $year, $number);
    }
}
