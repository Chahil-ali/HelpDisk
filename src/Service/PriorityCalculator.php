<?php

namespace App\Service;

use App\Enum\Priority;

/**
 * Calculates the priority from impact × urgency, with an ITIL-style matrix.
 * The same matrix is sent to the browser for the live preview: one rule, one place.
 */
final class PriorityCalculator
{
    /** MATRIX[impact][urgency] */
    private const MATRIX = [
        1 => [1 => Priority::BASSE, 2 => Priority::BASSE, 3 => Priority::MOYENNE],
        2 => [1 => Priority::BASSE, 2 => Priority::MOYENNE, 3 => Priority::HAUTE],
        3 => [1 => Priority::MOYENNE, 2 => Priority::HAUTE, 3 => Priority::URGENTE],
    ];

    public function calculate(int $impact, int $urgency): Priority
    {
        return self::MATRIX[$impact][$urgency]
            ?? throw new \InvalidArgumentException(\sprintf('Impact and urgency go from 1 to 3, got %d and %d.', $impact, $urgency));
    }

    /** @return array<int, array<int, int>> the matrix with plain integers, for JavaScript */
    public function matrix(): array
    {
        return array_map(static fn (array $row) => array_map(static fn (Priority $p) => $p->value, $row), self::MATRIX);
    }
}
