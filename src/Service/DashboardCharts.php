<?php

namespace App\Service;

use App\Enum\Priority;
use App\Enum\Status;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

/**
 * Turns the numbers of DashboardStats into Chart.js charts.
 * Fonts, tooltips and value labels are added by assets/controllers/charts_controller.js.
 */
final class DashboardCharts
{
    /** Same colors as --card and --border in tokens.css: a canvas cannot read CSS variables */
    private const CARD = '#ffffff';
    private const GRID = '#e1e6eb';

    /** Darker steps of the "Nouveau" blue and "Résolu" green, easier to tell apart for color-blind people */
    private const CREATED = '#2257c4';
    private const RESOLVED = '#17784a';

    public function __construct(private readonly ChartBuilderInterface $builder)
    {
    }

    /** @param array<string, int> $byStatus */
    public function status(array $byStatus): Chart
    {
        $statuses = array_map(Status::from(...), array_keys($byStatus));

        return $this->doughnut(
            array_map(static fn (Status $s) => $s->label(), $statuses),
            array_values($byStatus),
            array_map(static fn (Status $s) => $s->color(), $statuses),
        );
    }

    public function sla(int $met, int $late): Chart
    {
        return $this->doughnut(['Respecté', 'En retard'], [$met, $late], [Priority::BASSE->color(), Priority::URGENTE->color()]);
    }

    /** @param array<int, int> $byPriority */
    public function priority(array $byPriority): Chart
    {
        $priorities = array_map(Priority::from(...), array_keys($byPriority));

        return $this->bars(
            array_map(static fn (Priority $p) => $p->label(), $priorities),
            array_values($byPriority),
            array_map(static fn (Priority $p) => $p->color(), $priorities),
        );
    }

    /** @param array<string, int> $byCategory */
    public function category(array $byCategory): Chart
    {
        // One measure, one color: the bars are already named on the axis
        return $this->bars(array_keys($byCategory), array_values($byCategory), '#0e5c66', horizontal: true);
    }

    /** @param list<array{technician: \App\Entity\User, counts: array<int, int>, workload: int}> $lines */
    public function workload(array $lines): Chart
    {
        $datasets = [];
        foreach (Priority::cases() as $priority) {
            $datasets[] = [
                'label' => $priority->label(),
                // Length of the bar = points (count x weight), the same workload as in the metro and in AutoAssigner
                'data' => array_map(static fn (array $line) => $line['counts'][$priority->value] * $priority->value, $lines),
                'counts' => array_map(static fn (array $line) => $line['counts'][$priority->value], $lines),
                'backgroundColor' => $priority->color(),
                'borderColor' => self::CARD,
                'borderWidth' => ['right' => 2],
                'borderSkipped' => false,
                'maxBarThickness' => 22,
            ];
        }

        return $this->builder->createChart(Chart::TYPE_BAR)
            ->setData(['labels' => array_map(static fn (array $line) => $line['technician']->getFirstName(), $lines), 'datasets' => $datasets])
            ->setOptions([
                'indexAxis' => 'y',
                'maintainAspectRatio' => false,
                'plugins' => ['legend' => ['display' => false]],
                'scales' => [
                    'x' => ['stacked' => true, 'beginAtZero' => true, 'grace' => '8%', 'grid' => ['color' => self::GRID], 'ticks' => ['precision' => 0]],
                    'y' => ['stacked' => true, 'grid' => ['display' => false]],
                ],
            ]);
    }

    /** @param array{created: array<string, int>, resolved: array<string, int>} $activity */
    public function activity(array $activity): Chart
    {
        $line = static fn (string $label, array $data, string $color) => [
            'label' => $label,
            'data' => array_values($data),
            'borderColor' => $color,
            'backgroundColor' => $color,
            'borderWidth' => 2,
            // Smooth, but never below the real values
            'cubicInterpolationMode' => 'monotone',
            'pointRadius' => 0,
            'pointHoverRadius' => 5,
        ];

        return $this->builder->createChart(Chart::TYPE_LINE)
            ->setData([
                'labels' => array_map(static fn (string $day) => (new \DateTimeImmutable($day))->format('d/m'), array_keys($activity['created'])),
                'datasets' => [$line('Créés', $activity['created'], self::CREATED), $line('Résolus', $activity['resolved'], self::RESOLVED)],
            ])
            ->setOptions([
                'maintainAspectRatio' => false,
                'interaction' => ['mode' => 'index', 'intersect' => false],
                'plugins' => ['legend' => ['display' => false]],
                'scales' => [
                    'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 8, 'maxRotation' => 0]],
                    'y' => ['beginAtZero' => true, 'grid' => ['color' => self::GRID], 'ticks' => ['precision' => 0, 'maxTicksLimit' => 5]],
                ],
            ]);
    }

    /**
     * @param list<string> $labels
     * @param list<int>    $values
     * @param list<string> $colors
     */
    private function doughnut(array $labels, array $values, array $colors): Chart
    {
        return $this->builder->createChart(Chart::TYPE_DOUGHNUT)
            ->setData(['labels' => $labels, 'datasets' => [[
                'data' => $values,
                'backgroundColor' => $colors,
                'borderColor' => self::CARD,
                'borderWidth' => 3,
            ]]])
            // The legend is written in HTML next to the chart, with the numbers
            ->setOptions(['cutout' => '68%', 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]);
    }

    /**
     * @param list<string>        $labels
     * @param list<int>           $values
     * @param string|list<string> $colors
     */
    private function bars(array $labels, array $values, string|array $colors, bool $horizontal = false): Chart
    {
        // The value is written at the end of each bar, so the value axis is not needed
        $valueAxis = ['beginAtZero' => true, 'display' => false, 'grace' => '12%'];
        $nameAxis = ['grid' => ['display' => false], 'border' => ['color' => self::GRID]];

        return $this->builder->createChart(Chart::TYPE_BAR)
            ->setData(['labels' => $labels, 'datasets' => [[
                'label' => 'Tickets',
                'data' => $values,
                'backgroundColor' => $colors,
                'borderRadius' => 4,
                'maxBarThickness' => 24,
            ]]])
            ->setOptions([
                'indexAxis' => $horizontal ? 'y' : 'x',
                'maintainAspectRatio' => false,
                'layout' => ['padding' => $horizontal ? ['right' => 12] : ['top' => 22]],
                'plugins' => ['legend' => ['display' => false], 'valueLabels' => ['enabled' => true]],
                'scales' => $horizontal ? ['x' => $valueAxis, 'y' => $nameAxis] : ['x' => $nameAxis, 'y' => $valueAxis],
            ]);
    }
}
