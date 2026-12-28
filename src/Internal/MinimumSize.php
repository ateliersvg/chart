<?php

declare(strict_types=1);

namespace Atelier\Chart\Internal;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Model\ActivityChart;
use Atelier\Chart\Model\CartesianChart;
use Atelier\Chart\Model\ChartModel;
use Atelier\Chart\Model\DivergingBarChart;
use Atelier\Chart\Model\Gauge;
use Atelier\Chart\Model\PieChart;
use Atelier\Chart\Model\PointChart;
use Atelier\Chart\Model\Sparkline;
use Atelier\Chart\Model\StackedBarChart;
use Atelier\Chart\Model\StripChart;

/**
 * The smallest canvas of each chart family, checked for the size of a model and for the
 * size of a layout alike.
 *
 * @internal
 */
final class MinimumSize
{
    /** @var array<class-string<ChartModel>, array{float, float, string}> */
    private const array FAMILIES = [
        CartesianChart::class => [240.0, 180.0, 'Cartesian charts'],
        StackedBarChart::class => [240.0, 180.0, 'Stacked bar charts'],
        DivergingBarChart::class => [320.0, 240.0, 'Diverging bar charts'],
        PointChart::class => [320.0, 240.0, 'Point charts'],
        PieChart::class => [280.0, 240.0, 'Pie charts'],
        Gauge::class => [240.0, 160.0, 'Gauges'],
        Sparkline::class => [80.0, 24.0, 'Sparklines'],
        ActivityChart::class => [240.0, 180.0, 'Activity charts'],
        StripChart::class => [320.0, 160.0, 'Strip charts'],
    ];

    private function __construct()
    {
    }

    /**
     * @param class-string<ChartModel> $chart
     *
     * @throws InvalidArgumentException when the size is under the minimum of the family
     */
    public static function check(string $chart, float $width, float $height): void
    {
        if (!isset(self::FAMILIES[$chart])) {
            throw new InvalidArgumentException(\sprintf('Unsupported chart model %s.', $chart));
        }

        [$minimumWidth, $minimumHeight, $name] = self::FAMILIES[$chart];
        Input::dimensions($width, $height, $minimumWidth, $minimumHeight, $name);
    }
}
