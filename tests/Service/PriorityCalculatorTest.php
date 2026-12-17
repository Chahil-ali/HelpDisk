<?php

namespace App\Tests\Service;

use App\Enum\Priority;
use App\Service\PriorityCalculator;
use App\Service\SlaCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriorityCalculatorTest extends TestCase
{
    #[DataProvider('matrix')]
    public function testPriorityFollowsImpactAndUrgency(int $impact, int $urgency, Priority $expected): void
    {
        self::assertSame($expected, (new PriorityCalculator())->calculate($impact, $urgency));
    }

    public static function matrix(): iterable
    {
        yield 'one person, can wait' => [1, 1, Priority::BASSE];
        yield 'one person, annoying' => [1, 2, Priority::BASSE];
        yield 'one person, blocking' => [1, 3, Priority::MOYENNE];
        yield 'department, can wait' => [2, 1, Priority::BASSE];
        yield 'department, annoying' => [2, 2, Priority::MOYENNE];
        yield 'department, blocking' => [2, 3, Priority::HAUTE];
        yield 'company, can wait' => [3, 1, Priority::MOYENNE];
        yield 'company, annoying' => [3, 2, Priority::HAUTE];
        yield 'company, blocking' => [3, 3, Priority::URGENTE];
    }

    public function testUnknownValuesAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PriorityCalculator())->calculate(4, 1);
    }

    public function testDeadlineDependsOnPriority(): void
    {
        $sla = new SlaCalculator();
        $created = new \DateTimeImmutable('2026-03-02 09:00');

        self::assertEquals(new \DateTimeImmutable('2026-03-02 13:00'), $sla->dueAt($created, Priority::URGENTE));
        self::assertEquals(new \DateTimeImmutable('2026-03-03 09:00'), $sla->dueAt($created, Priority::HAUTE));
        self::assertEquals(new \DateTimeImmutable('2026-03-05 09:00'), $sla->dueAt($created, Priority::MOYENNE));
        self::assertEquals(new \DateTimeImmutable('2026-03-09 09:00'), $sla->dueAt($created, Priority::BASSE));
    }
}
