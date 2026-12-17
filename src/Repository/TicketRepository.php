<?php

namespace App\Repository;

use App\Entity\Ticket;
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
}
