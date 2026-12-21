<?php

namespace App\Dto;

use App\Entity\User;

/** One technician as seen by the AutoAssigner for one ticket. */
final readonly class AssignmentCandidate
{
    /** Points removed from the score of a specialist: worth one "HAUTE" ticket */
    public const SPECIALTY_BONUS = 3;

    public function __construct(
        public User $technician,
        public int $workload,
        public bool $specialist,
    ) {
    }

    /** The lowest score wins. */
    public function score(): int
    {
        return $this->workload - ($this->specialist ? self::SPECIALTY_BONUS : 0);
    }

    /** @return array<string, mixed> what the auto-assignment animation needs */
    public function toArray(): array
    {
        return [
            'id' => $this->technician->getId(),
            'name' => $this->technician->getFirstName(),
            'initials' => $this->technician->getInitials(),
            'color' => $this->technician->getAvatarColor(),
            'available' => $this->technician->isAvailable(),
            'workload' => $this->workload,
            'specialist' => $this->specialist,
            'score' => $this->score(),
        ];
    }
}
