<?php

namespace App\Service;

use App\Entity\Department;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Status;
use App\Repository\DepartmentRepository;
use App\Repository\TicketRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The company building as data: floors, desks, open tickets and technicians, with their positions.
 * The 3D scene (GET /api/building) and the 2D plan (Twig) both use it, so they always agree.
 *
 * Positions are in meters from the center of the floor: x = left/right, z = back/front.
 */
final class BuildingMap
{
    public const WIDTH = 15;
    public const DEPTH = 10.5;

    private const DESK_GAP_X = 2.35;
    private const DESK_GAP_Z = 2.6;

    public function __construct(
        private readonly DepartmentRepository $departments,
        private readonly TicketRepository $tickets,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return array{width: float, depth: float, departments: list<array<string, mixed>>, tickets: list<array<string, mixed>>, technicians: list<array<string, mixed>>}
     */
    public function data(User $user): array
    {
        // Only the tickets this person may see: the building never leaks somebody else's ticket
        $tickets = $this->tickets->visibleTo($user)
            ->andWhere('t.status IN (:open)')->setParameter('open', Status::open())
            ->orderBy('t.priority', 'DESC')->addOrderBy('t.dueAt', 'ASC')
            ->getQuery()->getResult();

        $openCount = array_count_values(array_map(static fn (Ticket $t) => $t->getDepartment()->getId(), $tickets));
        $departments = array_map(fn (Department $d) => [
            'id' => $d->getId(),
            'name' => $d->getName(),
            'floor' => $d->getFloor(),
            'floorLabel' => $d->getFloorLabel(),
            'open' => $openCount[$d->getId()] ?? 0,
            'desks' => array_map(fn (int $desk) => $this->deskPosition($d, $desk), range(1, $d->getDesks())),
        ], $this->departments->findByFloor());

        return [
            'width' => self::WIDTH,
            'depth' => self::DEPTH,
            'departments' => $departments,
            'tickets' => array_map($this->ticket(...), $tickets),
            'technicians' => $this->technicians($tickets, $user),
        ];
    }

    /**
     * The desks form 1 to 4 rows, centered on the floor.
     *
     * @return array{x: float, z: float}
     */
    public function deskPosition(Department $department, int $desk): array
    {
        $desks = $department->getDesks();
        $rows = match (true) {
            $desks <= 4 => 1,
            $desks <= 12 => 2,
            $desks <= 18 => 3,
            default => 4,
        };
        $columns = (int) ceil($desks / $rows);
        // A department may have lost desks since the ticket was created
        $index = min($desk, $desks) - 1;

        return [
            'x' => round(($index % $columns - ($columns - 1) / 2) * self::DESK_GAP_X, 3),
            'z' => round((intdiv($index, $columns) - ($rows - 1) / 2) * self::DESK_GAP_Z, 3),
        ];
    }

    /** @return array<string, mixed> */
    private function ticket(Ticket $ticket): array
    {
        return [
            'id' => $ticket->getId(),
            'reference' => $ticket->getReference(),
            'title' => $ticket->getTitle(),
            'departmentId' => $ticket->getDepartment()->getId(),
            'desk' => $ticket->getDeskNumber(),
            ...$this->deskPosition($ticket->getDepartment(), $ticket->getDeskNumber()),
            'priority' => $ticket->getPriority()->value,
            'priorityLabel' => $ticket->getPriority()->label(),
            'color' => $ticket->getPriority()->color(),
            'status' => $ticket->getStatus()->value,
            'statusLabel' => $ticket->getStatus()->label(),
            'late' => $ticket->isOverdue(),
            'technicianId' => $ticket->getAssignedTo()?->getId(),
            'cardUrl' => $this->urls->generate('app_ticket_card', ['id' => $ticket->getId()]),
        ];
    }

    /**
     * Each technician stands at the desk of the ticket they are working on (EN_COURS, the most urgent first).
     *
     * @param list<Ticket> $tickets sorted by priority
     *
     * @return list<array<string, mixed>>
     */
    private function technicians(array $tickets, User $user): array
    {
        $people = $user->isTechnician() ? [$user->getId() => $user] : [];
        $current = [];
        foreach ($tickets as $ticket) {
            if (null === $technician = $ticket->getAssignedTo()) {
                continue;
            }
            $people[$technician->getId()] = $technician;
            if (Status::EN_COURS === $ticket->getStatus()) {
                $current[$technician->getId()] ??= $ticket->getId();
            }
        }

        $people = array_filter($people, static fn (User $technician) => $technician->isAvailable());
        ksort($people);

        return array_map(static fn (User $technician) => [
            'id' => $technician->getId(),
            'name' => $technician->getFirstName(),
            'initials' => $technician->getInitials(),
            'color' => $technician->getAvatarColor(),
            'ticketId' => $current[$technician->getId()] ?? null,
        ], array_values($people));
    }
}
