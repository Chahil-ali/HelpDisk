<?php

namespace App\Dto;

use App\Entity\Category;
use App\Entity\Department;
use App\Enum\Priority;
use App\Enum\Status;

/** Values of the filter bar, shared by the table, the CSV export and the metro board. */
final class TicketFilter
{
    /** Value of $technician for tickets nobody has taken */
    public const UNASSIGNED = 'none';

    public ?string $q = null;
    public ?Status $status = null;
    public ?Priority $priority = null;
    /** Id of a technician, or self::UNASSIGNED */
    public ?string $technician = null;
    public ?Category $category = null;
    public ?Department $department = null;
    public ?\DateTimeImmutable $from = null;
    public ?\DateTimeImmutable $to = null;
    public bool $overdue = false;
    public bool $mine = false;
}
