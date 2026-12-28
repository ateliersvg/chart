<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Internal;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Internal\Input;
use Atelier\Chart\Internal\MinimumSize;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MinimumSize::class)]
#[UsesClass(Input::class)]
final class MinimumSizeTest extends TestCase
{
    /**
     * @param class-string<ChartModel> $chart
     */
    #[Test]
    #[DataProvider('families')]
    public function acceptsTheMinimumOfEachFamilyAndRejectsLess(string $chart, float $width, float $height, string $message): void
    {
        MinimumSize::check($chart, $width, $height);

        try {
            MinimumSize::check($chart, $width - 1.0, $height);
            self::fail('Expected a narrow canvas to be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        $this->expectExceptionMessage($message);
        MinimumSize::check($chart, $width, $height - 1.0);
    }

    /**
     * @return iterable<string, array{class-string<ChartModel>, float, float, string}>
     */
    public static function families(): iterable
    {
        yield 'cartesian' => [CartesianChart::class, 240.0, 180.0, 'Cartesian charts must be at least 240 by 180 finite pixels.'];
        yield 'stacked bar' => [StackedBarChart::class, 240.0, 180.0, 'Stacked bar charts must be at least 240 by 180 finite pixels.'];
        yield 'diverging bar' => [DivergingBarChart::class, 320.0, 240.0, 'Diverging bar charts must be at least 320 by 240 finite pixels.'];
        yield 'point' => [PointChart::class, 320.0, 240.0, 'Point charts must be at least 320 by 240 finite pixels.'];
        yield 'pie' => [PieChart::class, 280.0, 240.0, 'Pie charts must be at least 280 by 240 finite pixels.'];
        yield 'gauge' => [Gauge::class, 240.0, 160.0, 'Gauges must be at least 240 by 160 finite pixels.'];
        yield 'sparkline' => [Sparkline::class, 80.0, 24.0, 'Sparklines must be at least 80 by 24 finite pixels.'];
        yield 'activity' => [ActivityChart::class, 240.0, 180.0, 'Activity charts must be at least 240 by 180 finite pixels.'];
        yield 'strip' => [StripChart::class, 320.0, 160.0, 'Strip charts must be at least 320 by 160 finite pixels.'];
    }

    #[Test]
    public function rejectsAModelOfNoKnownFamily(): void
    {
        $model = new class implements ChartModel {
            public function width(): float
            {
                return 720.0;
            }

            public function height(): float
            {
                return 420.0;
            }

            public function title(): string
            {
                return 'Custom';
            }

            public function description(): ?string
            {
                return null;
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported chart model');

        MinimumSize::check($model::class, 720.0, 420.0);
    }
}
