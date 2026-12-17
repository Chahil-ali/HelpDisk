<?php

namespace App\Enum;

/**
 * Ticket priority. The integer value is also the "weight" of the priority:
 * it sorts tickets in SQL and measures the workload of a technician.
 */
enum Priority: int
{
    case BASSE = 1;
    case MOYENNE = 2;
    case HAUTE = 3;
    case URGENTE = 4;

    public function label(): string
    {
        return match ($this) {
            self::BASSE => 'Basse',
            self::MOYENNE => 'Moyenne',
            self::HAUTE => 'Haute',
            self::URGENTE => 'Urgente',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BASSE => '#3e9b6a',
            self::MOYENNE => '#c9a20b',
            self::HAUTE => '#dd6b20',
            self::URGENTE => '#d23c3c',
        };
    }

    /** Service level agreement: hours allowed to solve the ticket. */
    public function slaHours(): int
    {
        return match ($this) {
            self::URGENTE => 4,
            self::HAUTE => 24,
            self::MOYENNE => 72,
            self::BASSE => 7 * 24,
        };
    }

    public function slaLabel(): string
    {
        return match ($this) {
            self::URGENTE => '4 heures',
            self::HAUTE => '24 heures',
            self::MOYENNE => '72 heures',
            self::BASSE => '7 jours',
        };
    }
}
