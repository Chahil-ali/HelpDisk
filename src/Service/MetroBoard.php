<?php

namespace App\Service;

use App\Dto\TicketFilter;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Status;
use App\Repository\TicketRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

/** Sorts the tickets into stations (one line) or into one line per technician. */
final class MetroBoard
{
    /** The FERME station only shows the latest arrivals: the table has them all */
    public const CLOSED_SHOWN = 8;

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly UserRepository $users,
    ) {
    }

    /** @return array{stations: array<string, list<Ticket>>, closedTotal: int} */
    public function stations(TicketFilter $filter, User $user): array
    {
        $stations = array_fill_keys(array_column(Status::cases(), 'value'), []);
        foreach ($this->activeTickets($filter, $user) as $ticket) {
            $stations[$ticket->getStatus()->value][] = $ticket;
        }

        $closed = new Paginator($this->tickets->filtered($filter, $user)
            ->andWhere('t.status = :closed')->setParameter('closed', Status::FERME)
            ->orderBy('t.closedAt', 'DESC')
            ->setMaxResults(self::CLOSED_SHOWN), fetchJoinCollection: false);
        $stations[Status::FERME->value] = iterator_to_array($closed, false);

        return ['stations' => $stations, 'closedTotal' => \count($closed)];
    }

    /**
     * A manager sees every line, a technician only their own.
     *
     * @return array{unassigned: list<Ticket>, lines: list<array{technician: User, workload: int, stations: array<string, list<Ticket>>}>, maxWorkload: int}
     */
    public function lines(TicketFilter $filter, User $user): array
    {
        $workloads = $this->tickets->workloadByTechnician();
        $lines = [];
        foreach ($this->users->findTechnicians() as $technician) {
            if (User::ROLE_ADMIN === $user->getMainRole() || $technician === $user) {
                $lines[$technician->getId()] = [
                    'technician' => $technician,
                    'workload' => $workloads[$technician->getId()] ?? 0,
                    'stations' => ['NOUVEAU' => [], 'EN_COURS' => [], 'EN_ATTENTE' => [], 'RESOLU' => []],
                ];
            }
        }

        $unassigned = [];
        foreach ($this->activeTickets($filter, $user) as $ticket) {
            $technicianId = $ticket->getAssignedTo()?->getId();
            if (null === $technicianId) {
                $unassigned[] = $ticket;
            } elseif (isset($lines[$technicianId])) {
                $lines[$technicianId]['stations'][$ticket->getStatus()->value][] = $ticket;
            }
        }

        return ['unassigned' => $unassigned, 'lines' => array_values($lines), 'maxWorkload' => max([1, ...array_column($lines, 'workload')])];
    }

    /** @return list<Ticket> everything that is not closed, the most urgent first */
    private function activeTickets(TicketFilter $filter, User $user): array
    {
        return $this->tickets->filtered($filter, $user)
            ->andWhere('t.status != :closed')->setParameter('closed', Status::FERME)
            ->orderBy('t.priority', 'DESC')
            ->addOrderBy('t.dueAt', 'ASC')
            ->getQuery()->getResult();
    }
}
