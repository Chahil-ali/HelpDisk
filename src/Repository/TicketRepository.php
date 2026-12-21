<?php

namespace App\Repository;

use App\Dto\TicketFilter;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Status;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Ticket> */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * Base of every list: the tickets this person may see, with their relations already loaded (no N+1).
     * Same rule as TicketVoter::VIEW, written in SQL.
     */
    public function visibleTo(User $user): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t')
            ->addSelect('category', 'department', 'creator', 'technician')
            ->join('t.category', 'category')
            ->join('t.department', 'department')
            ->join('t.createdBy', 'creator')
            ->leftJoin('t.assignedTo', 'technician');

        return match ($user->getMainRole()) {
            User::ROLE_ADMIN => $qb,
            User::ROLE_TECH => $qb->andWhere('t.assignedTo = :me OR t.assignedTo IS NULL OR t.createdBy = :me')->setParameter('me', $user),
            default => $qb->andWhere('t.createdBy = :me')->setParameter('me', $user),
        };
    }

    /** Adds the values of the filter bar. */
    public function filtered(TicketFilter $filter, User $user): QueryBuilder
    {
        $qb = $this->visibleTo($user);

        if (null !== $filter->q) {
            $qb->andWhere('t.reference LIKE :q OR t.title LIKE :q OR t.description LIKE :q')
                ->setParameter('q', '%'.addcslashes($filter->q, '%_\\').'%');
        }
        foreach (['status', 'priority', 'category', 'department'] as $field) {
            if (null !== $filter->$field) {
                $qb->andWhere("t.$field = :$field")->setParameter($field, $filter->$field);
            }
        }
        if (TicketFilter::UNASSIGNED === $filter->technician) {
            $qb->andWhere('t.assignedTo IS NULL');
        } elseif (null !== $filter->technician) {
            $qb->andWhere('t.assignedTo = :technician')->setParameter('technician', (int) $filter->technician);
        }
        if (null !== $filter->from) {
            $qb->andWhere('t.createdAt >= :from')->setParameter('from', $filter->from->setTime(0, 0));
        }
        if (null !== $filter->to) {
            $qb->andWhere('t.createdAt < :to')->setParameter('to', $filter->to->setTime(0, 0)->modify('+1 day'));
        }
        if ($filter->overdue) {
            $qb->andWhere('t.status IN (:open)')->andWhere('t.dueAt < :now')
                ->setParameter('open', Status::open())->setParameter('now', new \DateTimeImmutable());
        }
        if ($filter->mine) {
            $qb->andWhere('t.assignedTo = :mine OR t.createdBy = :mine')->setParameter('mine', $user);
        }

        return $qb;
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
