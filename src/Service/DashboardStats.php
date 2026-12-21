<?php

namespace App\Service;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Priority;
use App\Enum\Status;
use App\Repository\TicketRepository;
use App\Repository\UserRepository;

/**
 * Every number of the dashboard. The counting is done by the database (COUNT, SUM, GROUP BY):
 * a fixed number of small queries, whatever the number of tickets.
 */
final class DashboardStats
{
    /** Period of the averages, of the SLA chart and of the "created / resolved" chart */
    public const DAYS = 30;

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly UserRepository $users,
    ) {
    }

    /** @return array{open: int, urgent: int, overdue: int, resolvedToday: int, resolutionMinutes: ?float, responseMinutes: ?float, slaMet: int, slaLate: int} */
    public function figures(): array
    {
        $open = $this->tickets->createQueryBuilder('t')
            ->select('COUNT(t.id) AS total')
            ->addSelect('SUM(CASE WHEN t.priority = :urgent THEN 1 ELSE 0 END) AS urgent')
            ->addSelect('SUM(CASE WHEN t.dueAt < :now THEN 1 ELSE 0 END) AS overdue')
            ->where('t.status IN (:open)')
            ->setParameter('urgent', Priority::URGENTE)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('open', Status::open())
            ->getQuery()->getSingleResult();

        // Only the dates are read (no entity): the averages are computed in PHP because
        // each database has its own functions to subtract two dates.
        $solved = $this->tickets->createQueryBuilder('t')
            ->select('t.createdAt', 't.resolvedAt', 't.dueAt')
            ->where('t.resolvedAt >= :since')->setParameter('since', $this->firstDay())
            ->getQuery()->getArrayResult();
        $responses = $this->tickets->createQueryBuilder('t')
            ->select('t.createdAt', 't.firstResponseAt')
            ->where('t.firstResponseAt >= :since')->setParameter('since', $this->firstDay())
            ->getQuery()->getArrayResult();

        $today = new \DateTimeImmutable('today');
        $slaMet = \count(array_filter($solved, static fn (array $t) => $t['resolvedAt'] <= $t['dueAt']));

        return [
            'open' => (int) $open['total'],
            'urgent' => (int) $open['urgent'],
            'overdue' => (int) $open['overdue'],
            'resolvedToday' => \count(array_filter($solved, static fn (array $t) => $t['resolvedAt'] >= $today)),
            'resolutionMinutes' => $this->averageMinutes($solved, 'resolvedAt'),
            'responseMinutes' => $this->averageMinutes($responses, 'firstResponseAt'),
            'slaMet' => $slaMet,
            'slaLate' => \count($solved) - $slaMet,
        ];
    }

    /** @return array<string, int> status => number of tickets, in the order of the metro line */
    public function byStatus(): array
    {
        return $this->countBy('t.status', array_column(Status::cases(), 'value'), openOnly: false);
    }

    /** @return array<int, int> priority => number of open tickets, from low to urgent */
    public function byPriority(): array
    {
        return $this->countBy('t.priority', array_column(Priority::cases(), 'value'), openOnly: true);
    }

    /** @return array<string, int> category name => number of tickets, the biggest first */
    public function byCategory(): array
    {
        $rows = $this->tickets->createQueryBuilder('t')
            ->select('c.name AS name', 'COUNT(t.id) AS total')
            ->join('t.category', 'c')
            ->groupBy('c.id', 'c.name')
            ->orderBy('total', 'DESC')->addOrderBy('c.name')
            ->getQuery()->getArrayResult();

        return array_map('intval', array_column($rows, 'total', 'name'));
    }

    /**
     * Open tickets of each technician, by priority.
     *
     * @return list<array{technician: User, counts: array<int, int>, workload: int}>
     */
    public function workload(): array
    {
        $rows = $this->tickets->createQueryBuilder('t')
            ->select('IDENTITY(t.assignedTo) AS technician', 't.priority AS priority', 'COUNT(t.id) AS total')
            ->where('t.assignedTo IS NOT NULL')->andWhere('t.status IN (:open)')
            ->setParameter('open', Status::open())
            ->groupBy('t.assignedTo', 't.priority')
            ->getQuery()->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['technician']][$row['priority']->value] = (int) $row['total'];
        }

        $lines = [];
        foreach ($this->users->findTechnicians() as $technician) {
            $byPriority = ($counts[$technician->getId()] ?? []) + array_fill_keys(array_column(Priority::cases(), 'value'), 0);
            ksort($byPriority);
            $workload = 0;
            foreach ($byPriority as $priority => $total) {
                $workload += $priority * $total;
            }
            $lines[] = ['technician' => $technician, 'counts' => $byPriority, 'workload' => $workload];
        }

        return $lines;
    }

    /** @return array{created: array<string, int>, resolved: array<string, int>} "Y-m-d" => number, for the last 30 days */
    public function activity(): array
    {
        $days = [];
        for ($day = $this->firstDay(), $i = 0; $i < self::DAYS; ++$i, $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = 0;
        }

        $result = [];
        foreach (['created' => 't.createdAt', 'resolved' => 't.resolvedAt'] as $name => $field) {
            $dates = $this->tickets->createQueryBuilder('t')
                ->select("$field AS date")
                ->where("$field >= :since")->setParameter('since', $this->firstDay())
                ->getQuery()->getArrayResult();
            $result[$name] = $days;
            foreach ($dates as ['date' => $date]) {
                if (isset($days[$key = $date->format('Y-m-d')])) {
                    ++$result[$name][$key];
                }
            }
        }

        return $result;
    }

    /** @return list<Ticket> open tickets this person may open (radar) */
    public function openTickets(User $user): array
    {
        return $this->tickets->visibleTo($user)
            ->andWhere('t.status IN (:open)')->setParameter('open', Status::open())
            ->orderBy('t.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** First of the last 30 days, at midnight. */
    private function firstDay(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(\sprintf('today -%d days', self::DAYS - 1));
    }

    /**
     * @param list<int|string> $keys every possible value, so that a value without ticket shows 0
     *
     * @return array<int|string, int>
     */
    private function countBy(string $field, array $keys, bool $openOnly): array
    {
        $qb = $this->tickets->createQueryBuilder('t')->select("$field AS value", 'COUNT(t.id) AS total')->groupBy($field);
        if ($openOnly) {
            $qb->where('t.status IN (:open)')->setParameter('open', Status::open());
        }

        $counts = array_fill_keys($keys, 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $counts[$row['value']->value] = (int) $row['total'];
        }

        return $counts;
    }

    /** @param list<array<string, ?\DateTimeImmutable>> $rows */
    private function averageMinutes(array $rows, string $end): ?float
    {
        if (!$rows) {
            return null;
        }
        $seconds = array_map(static fn (array $row) => $row[$end]->getTimestamp() - $row['createdAt']->getTimestamp(), $rows);

        return array_sum($seconds) / \count($seconds) / 60;
    }
}
