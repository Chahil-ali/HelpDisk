<?php

namespace App\Service;

use App\Dto\AssignmentCandidate;
use App\Dto\AutoAssignment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Exception\TicketActionRefused;
use App\Repository\TicketRepository;
use App\Repository\UserRepository;

/**
 * Chooses the best technician for a ticket.
 *
 * score = workload (URGENTE 4, HAUTE 3, MOYENNE 2, BASSE 1 for each open ticket)
 *         − 3 when the category of the ticket is one of their specialties
 *
 * The lowest score wins. On a tie, the technician assigned least recently wins (round robin).
 * Absent technicians are never chosen.
 */
final class AutoAssigner
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TicketRepository $tickets,
        private readonly TicketAssigner $assigner,
    ) {
    }

    /** @param User|null $actor null when the system assigns on creation */
    public function assign(Ticket $ticket, ?User $actor): AutoAssignment
    {
        $candidates = $this->candidates($ticket);
        $available = array_filter($candidates, static fn (AssignmentCandidate $c) => $c->technician->isAvailable());
        if ([] === $available) {
            throw new TicketActionRefused('Aucun technicien n\'est disponible pour le moment.');
        }

        usort($available, $this->compare(...));
        $chosen = $available[0];

        $this->assigner->assign($ticket, $chosen->technician, $actor, \sprintf(
            'Assigné automatiquement à %s (charge : %d, spécialité : %s)',
            $chosen->technician->getFullName(),
            $chosen->workload,
            $chosen->specialist ? 'oui' : 'non',
        ));

        return new AutoAssignment($ticket, $chosen, $candidates);
    }

    /** @return list<AutoAssignment> every unassigned NOUVEAU ticket, the most urgent first */
    public function assignAll(User $actor): array
    {
        return array_map(
            // The workload is read again for each ticket, so the work is spread fairly
            fn (Ticket $ticket) => $this->assign($ticket, $actor),
            $this->tickets->findUnassigned(),
        );
    }

    /** @return list<AssignmentCandidate> */
    private function candidates(Ticket $ticket): array
    {
        $workloads = $this->tickets->workloadByTechnician();

        return array_map(static fn (User $technician) => new AssignmentCandidate(
            $technician,
            $workloads[$technician->getId()] ?? 0,
            $technician->hasSpecialty($ticket->getCategory()),
        ), $this->users->findTechnicians());
    }

    private function compare(AssignmentCandidate $a, AssignmentCandidate $b): int
    {
        return [$a->score(), $a->technician->getLastAssignedAt()?->getTimestamp() ?? 0, $a->technician->getId()]
            <=> [$b->score(), $b->technician->getLastAssignedAt()?->getTimestamp() ?? 0, $b->technician->getId()];
    }
}
