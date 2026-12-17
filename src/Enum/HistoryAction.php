<?php

namespace App\Enum;

enum HistoryAction: string
{
    case CREATED = 'CREATED';
    case ASSIGNED = 'ASSIGNED';
    case STATUS_CHANGED = 'STATUS_CHANGED';
    case PRIORITY_CHANGED = 'PRIORITY_CHANGED';
    case COMMENTED = 'COMMENTED';

    /** Name of the icon in templates/_icons.html.twig */
    public function icon(): string
    {
        return match ($this) {
            self::CREATED => 'plus',
            self::ASSIGNED => 'user',
            self::STATUS_CHANGED => 'swap',
            self::PRIORITY_CHANGED => 'flag',
            self::COMMENTED => 'comment',
        };
    }
}
