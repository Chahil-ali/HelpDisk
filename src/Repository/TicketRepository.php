<?php

namespace App\Repository;

use App\Entity\Ticket;
use App\Enum\Status;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Ticket> */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /** Highest reference of a year, e.g. "HD-2026-0042", or null when the year has no ticket yet. */
    public function findLastReference(int $year): ?string
    {
        $row = $this->createQueryBuilder('t')
            ->select('t.reference')
            ->where('t.reference LIKE :prefix')
            ->setParameter('prefix', \sprintf('HD-%d-%%', $year))
            // Longest first, so HD-2026-10000 comes after HD-2026-9999
            ->orderBy('LENGTH(t.reference)', 'DESC')
            ->addOrderBy('t.reference', 'DESC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        return $row['reference'] ?? null;
    }

    /** @return list<Ticket> NOUVEAU tickets without technician, the most urgent first */
    public function findUnassigned(?int $limit = null): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.status = :new')
            ->andWhere('t.assignedTo IS NULL')
            ->setParameter('new', Status::NOUVEAU)
            ->orderBy('t.priority', 'DESC')
            ->addOrderBy('t.dueAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Workload = sum of the priorities (1 to 4) of the open tickets.
     *
     * @return array<int, int> technician id => workload
     */
    public function workloadByTechnician(): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('IDENTITY(t.assignedTo) AS technician', 'SUM(t.priority) AS workload')
            ->where('t.assignedTo IS NOT NULL')
            ->andWhere('t.status IN (:open)')
            ->setParameter('open', Status::open())
            ->groupBy('t.assignedTo')
            ->getQuery()->getArrayResult();

        return array_map('intval', array_column($rows, 'workload', 'technician'));
    }
}
