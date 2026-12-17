<?php

namespace App\Enum;

/** The five places of the workflow, shown as five metro stations. */
enum Status: string
{
    case NOUVEAU = 'NOUVEAU';
    case EN_COURS = 'EN_COURS';
    case EN_ATTENTE = 'EN_ATTENTE';
    case RESOLU = 'RESOLU';
    case FERME = 'FERME';

    public function label(): string
    {
        return match ($this) {
            self::NOUVEAU => 'Nouveau',
            self::EN_COURS => 'En cours',
            self::EN_ATTENTE => 'En attente',
            self::RESOLU => 'Résolu',
            self::FERME => 'Fermé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NOUVEAU => '#2f6fdb',
            self::EN_COURS => '#7a4fd0',
            self::EN_ATTENTE => '#c98a0b',
            self::RESOLU => '#1f8a55',
            self::FERME => '#7c8791',
        };
    }

    /** Open = somebody still has work to do on it. */
    public function isOpen(): bool
    {
        return \in_array($this, self::open(), true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::NOUVEAU, self::EN_COURS, self::EN_ATTENTE];
    }
}
