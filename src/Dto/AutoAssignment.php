<?php

namespace App\Dto;

use App\Entity\Ticket;

/** Result of one automatic assignment: who was compared, who was chosen and why. */
final readonly class AutoAssignment
{
    /** @param list<AssignmentCandidate> $candidates all technicians, absent ones included */
    public function __construct(
        public Ticket $ticket,
        public AssignmentCandidate $chosen,
        public array $candidates,
    ) {
    }

    /** Short reason, in French, shown in the toast. */
    public function reason(): string
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->technician->isAvailable() && $candidate->workload < $this->chosen->workload) {
                return \sprintf('spécialiste, charge %d', $this->chosen->workload);
            }
        }

        return $this->chosen->specialist ? 'charge la plus faible, spécialiste' : 'charge la plus faible';
    }

    public function message(): string
    {
        return \sprintf('%s → assigné à %s (%s)', $this->ticket->getReference(), $this->chosen->technician->getFirstName(), $this->reason());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ticketId' => $this->ticket->getId(),
            'reference' => $this->ticket->getReference(),
            'chosenId' => $this->chosen->technician->getId(),
            'message' => $this->message(),
            'candidates' => array_map(static fn (AssignmentCandidate $c) => $c->toArray(), $this->candidates),
        ];
    }
}
