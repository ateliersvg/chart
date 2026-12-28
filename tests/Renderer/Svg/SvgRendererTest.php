<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Renderer\Svg;

use Atelier\Chart\Chart;
use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Internal\MinimumSize;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\FrameBuilder;
use Atelier\Chart\Layout\Keys;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Layout\TitlePosition;
use Atelier\Chart\Model\ActivityCell;
use Atelier\Chart\Model\ActivityChart;
use Atelier\Chart\Model\BarOrientation;
use Atelier\Chart\Model\CartesianChart;
use Atelier\Chart\Model\ChartKind;
use Atelier\Chart\Model\ChartModel;
use Atelier\Chart\Model\DivergingBarChart;
use Atelier\Chart\Model\Gauge;
use Atelier\Chart\Model\PieChart;
use Atelier\Chart\Model\Point;
use Atelier\Chart\Model\PointChart;
use Atelier\Chart\Model\PointSeries;
use Atelier\Chart\Model\Series;
use Atelier\Chart\Model\Slice;
use Atelier\Chart\Model\Sparkline;
use Atelier\Chart\Model\StackedBarChart;
use Atelier\Chart\Model\StripChart;
use Atelier\Chart\Model\StripSegment;
use Atelier\Chart\Renderer\Svg\SvgRenderer;
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;
use Atelier\Chart\Scale\LinearScale;
use Atelier\Chart\Theme\Theme;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Size;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SvgRenderer::class)]
#[UsesClass(CartesianChart::class)]
#[UsesClass(DivergingBarChart::class)]
#[UsesClass(Gauge::class)]
#[UsesClass(ActivityCell::class)]
#[UsesClass(ActivityChart::class)]
#[UsesClass(PieChart::class)]
#[UsesClass(Point::class)]
#[UsesClass(PointChart::class)]
#[UsesClass(PointSeries::class)]
#[UsesClass(Slice::class)]
#[UsesClass(Sparkline::class)]
#[UsesClass(StackedBarChart::class)]
#[UsesClass(StripChart::class)]
#[UsesClass(StripSegment::class)]
#[UsesClass(LinearScale::class)]
#[UsesClass(ChartLayout::class)]
#[UsesClass(FrameBuilder::class)]
#[UsesClass(Keys::class)]
#[UsesClass(MinimumSize::class)]
final class SvgRendererTest extends TestCase
{
    #[Test]
    public function roundsGroupedBarWidthsConsistentlyAcrossPhpVersions(): void
    {
        $chart = Chart::bar()
            ->title('Quarterly revenue')
            ->series('2025', ['Q1' => 18, 'Q2' => 32, 'Q3' => 24, 'Q4' => 42])
            ->series('2026', ['Q1' => 26, 'Q2' => 24, 'Q3' => 38, 'Q4' => 35])
            ->build();

        $xml = new \DOMDocument();
        $xml->loadXML(Chart::render($chart, options: new SvgRenderOptions(dataAttributes: true)));
        $bars = (new \DOMXPath($xml))->query('//*[local-name()="rect"][@data-series]');
        self::assertNotFalse($bars);
        self::assertCount(8, $bars);
        foreach ($bars as $bar) {
            self::assertInstanceOf(\DOMElement::class, $bar);
            self::assertSame('54.91', $bar->getAttribute('width'));
        }
    }

    #[Test]
    public function rendersAccessibleGroupedBarsWithDataAttributes(): void
    {
        $chart = Chart::bar()
            ->title('Revenue')
            ->description('Two years.')
            ->series('2025', ['Q1' => 18, 'Q2' => 27])
            ->series('2026', ['Q1' => 24, 'Q2' => 31])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertStringContainsString('role="img"', $svg);
        self::assertStringContainsString('role="img" aria-label="Revenue"', $svg);
        self::assertStringContainsString('<title>Revenue</title>', $svg);
        self::assertStringContainsString('<desc>Two years. Chart data.', $svg);
        self::assertStringNotContainsString(' id=', $svg);
        self::assertSame(4, substr_count($svg, 'class="atelier-chart__bar"'));
        self::assertStringContainsString('data-series="2025" data-category="Q1" data-value="18"', $svg);
        self::assertStringContainsString('class="atelier-chart__tick-label">20</text>', $svg);
    }

    #[Test]
    public function rendersMultipleInlineChartsWithoutCollidingAccessibilityIds(): void
    {
        $chart = new CartesianChart(
            ChartKind::Bar,
            ['Q1'],
            [new Series('2025', [18.0])],
            'Revenue',
        );

        $renderer = new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true));
        $html = $renderer->render($chart, Theme::default()).$renderer->render($chart, Theme::default());

        self::assertSame(0, substr_count($html, ' id='));
        self::assertSame(2, substr_count($html, '<desc>Chart data.'));
    }

    #[Test]
    public function rejectsLegendsThatCannotFitTheirCanvas(): void
    {
        $models = [
            Chart::pie()->size(280, 240)->slice(str_repeat('Wide label ', 5), 1)->build(),
            Chart::gauge(50)->size(240, 160)->label('An exceptionally long current value')->series('Target', 60)->build(),
            Chart::strip()->size(320, 160)->segment(1, str_repeat('Wide label ', 5))->build(),
            Chart::radar()->size(240, 180)
                ->series('One long legend', ['A' => 1, 'B' => 2, 'C' => 3])
                ->series('Two long legend', ['A' => 2, 'B' => 3, 'C' => 4])
                ->build(),
        ];
        $rejected = 0;

        foreach ($models as $model) {
            try {
                (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($model, Theme::default());
            } catch (InvalidArgumentException) {
                ++$rejected;
            }
        }

        self::assertSame(count($models), $rejected);
    }

    #[Test]
    public function rendersNegativeBarsAroundTheZeroBaseline(): void
    {
        $chart = new CartesianChart(
            ChartKind::Bar,
            ['Loss', 'Gain'],
            [new Series('Change', [-12.0, 17.0])],
            'Change',
        );

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertStringContainsString('data-value="-12"', $svg);
        self::assertStringContainsString('class="atelier-chart__baseline"', $svg);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__bar"'));
    }

    #[Test]
    public function rendersLinesAndPointGeometry(): void
    {
        $chart = Chart::line()
            ->series('Trend', ['Mon' => 1, 'Tue' => 3, 'Wed' => 2])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::dark());

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__line"'));
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__point"'));
        self::assertStringContainsString('fill="#151821"', $svg);
    }

    #[Test]
    public function rendersAnAreaBelowItsLine(): void
    {
        $chart = Chart::area()
            ->series('Visits', ['01' => 12, '02' => 17, '03' => 14])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::warm());

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__area"'));
        self::assertSame(1, substr_count($svg, 'class="atelier-chart__line"'));
        self::assertLessThan(
            strpos($svg, 'class="atelier-chart__line"'),
            strpos($svg, 'class="atelier-chart__area"'),
        );
    }

    #[Test]
    public function rendersRadarGeometryAndSeriesMetadata(): void
    {
        $chart = Chart::radar()
            ->series('Current', ['Speed' => 72, 'Quality' => 84, 'Reach' => 66, 'Trust' => 90])
            ->series('Target', ['Speed' => 85, 'Quality' => 92, 'Reach' => 80, 'Trust' => 95])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::warm());

        self::assertSame(5, substr_count($svg, 'class="atelier-chart__radar-grid"'));
        self::assertSame(5, substr_count($svg, 'class="atelier-chart__radar-level"'));
        self::assertSame(4, substr_count($svg, 'class="atelier-chart__radar-axis"'));
        self::assertSame(1, substr_count($svg, 'class="atelier-chart__radar-center"'));
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__radar-series"'));
        self::assertSame(8, substr_count($svg, 'class="atelier-chart__radar-point"'));
        self::assertStringContainsString('data-series="Current"', $svg);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__radar-series" stroke='));
        self::assertStringContainsString('stroke-dasharray="8 6"', $svg);
    }

    #[Test]
    public function rendersASmoothLineThatStillPassesThroughEveryPoint(): void
    {
        $chart = Chart::line()
            ->smooth()
            ->series('Trend', ['Mon' => 12, 'Tue' => 18, 'Wed' => 14, 'Thu' => 24])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(3, substr_count($svg, ' C '));
        self::assertSame(4, substr_count($svg, 'class="atelier-chart__point"'));
    }

    #[Test]
    public function rendersAThemedGaugeWithBounds(): void
    {
        $chart = Chart::gauge(72.0)
            ->range(0.0, 100.0)
            ->unit('%')
            ->color('#123456')
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::dark());

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__gauge-track"'));
        self::assertSame(1, substr_count($svg, 'class="atelier-chart__gauge-value"'));
        self::assertStringContainsString('stroke="#123456"', $svg);
        self::assertStringNotContainsString(' 0 1 1 ', $svg);
        self::assertStringContainsString('class="atelier-chart__gauge-label">72%</text>', $svg);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__gauge-bound"'));
    }

    #[Test]
    public function omitsGaugeValueArcAtItsMinimum(): void
    {
        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render(Chart::gauge(0.0)->build(), Theme::default());

        self::assertSame(0, substr_count($svg, 'class="atelier-chart__gauge-value"'));
    }

    #[Test]
    public function thickensGaugeArcsWithTheirRadius(): void
    {
        $strokeWidth = static function (float $width, float $height): float {
            $svg = self::renderWithLayout(Chart::gauge(78.0)->series('Previous', 64.0)->size($width, $height)->build(), new ChartLayout());
            self::assertSame(1, preg_match('/class="atelier-chart__gauge-track"[^>]*stroke-width="([\d.]+)"/', $svg, $match));

            return (float) $match[1];
        };

        self::assertSame(12.0, $strokeWidth(360.0, 220.0));
        self::assertGreaterThan(24.0, $strokeWidth(720.0, 378.0));
    }

    #[Test]
    public function keepsThickGaugeArcsInsideTheirBand(): void
    {
        $cases = [
            [1200.0, 480.0, 1, new ChartLayout()],
            [900.0, 400.0, 1, new ChartLayout()],
            [1600.0, 640.0, 1, new ChartLayout()],
            [1400.0, 520.0, 1, new ChartLayout(title: false)],
            [1600.0, 600.0, 1, new ChartLayout(title: false)],
            [1400.0, 560.0, 3, new ChartLayout()],
        ];

        foreach ($cases as [$width, $height, $seriesCount, $layout]) {
            $builder = Chart::gauge(78.0)->title('Confidence')->size($width, $height);
            for ($index = 1; $index < $seriesCount; ++$index) {
                $builder = $builder->series('S'.$index, 50.0);
            }
            $svg = self::renderWithLayout($builder->build(), $layout);
            $case = \sprintf('%dx%d, %d series', $width, $height, $seriesCount);

            self::assertSame(1, preg_match('/d="M [\d.]+ ([\d.]+) A ([\d.]+) [^"]*"[^>]*class="atelier-chart__gauge-track"[^>]*stroke-width="([\d.]+)"/', $svg, $arc), $case);
            [, $centerY, $radius, $strokeWidth] = array_map(floatval(...), $arc);
            self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__gauge-bound"/', $svg, $bound), $case);
            $top = ($layout->title ? 36.0 : 6.0) + (1 < $seriesCount ? 26.0 : 0.0);

            self::assertGreaterThanOrEqual($top, $centerY - $radius - $strokeWidth / 2.0, $case.': the arc stays under the title and legend');
            self::assertLessThanOrEqual((float) $bound[1] - 10.0, $centerY + $strokeWidth / 2.0, $case.': the arc ends above its bounds');
            self::assertLessThanOrEqual($height - 4.0, (float) $bound[1], $case.': the bounds stay on the canvas');
        }
    }

    #[Test]
    public function rendersAThreeSeriesGaugeAsConcentricArcs(): void
    {
        $chart = Chart::gauge(78.0)
            ->label('Overall')
            ->series('Quality', 86.0)
            ->series('Readiness', 71.0)
            ->unit('%')
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::alto());

        self::assertSame(3, substr_count($svg, 'class="atelier-chart__gauge-track"'));
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__gauge-value"'));
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__gauge-series-label"'));
        self::assertStringContainsString('Overall 78%', $svg);
        self::assertStringContainsString('Quality 86%', $svg);
        self::assertStringContainsString('Readiness 71%', $svg);
    }

    #[Test]
    public function rendersPieSlicesWithExplicitPercentages(): void
    {
        $chart = Chart::pie()
            ->title('Traffic sources')
            ->slice('Direct', 45.0)
            ->slice('Search', 35.0)
            ->slice('Partners', 20.0)
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::alto());

        self::assertSame(3, substr_count($svg, 'class="atelier-chart__pie-slice"'));
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__pie-value"'));
        self::assertStringContainsString('data-label="Direct" data-value="45" data-ratio="0.45"', $svg);
        self::assertStringContainsString('class="atelier-chart__pie-value">45%</text>', $svg);
        self::assertStringNotContainsString('atelier-chart__donut-total', $svg);
    }

    #[Test]
    public function rendersAFullDonutWithoutCollapsingItsArc(): void
    {
        $chart = Chart::donut()
            ->slice('Complete', 100.0)
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__pie-slice"'));
        self::assertStringContainsString('class="atelier-chart__donut-total">100</text>', $svg);
        self::assertGreaterThanOrEqual(4, substr_count($svg, ' A '));
    }

    #[Test]
    public function rendersANarrowFullPieWithACompactLegend(): void
    {
        $chart = Chart::pie()
            ->size(320.0, 300.0)
            ->slice('Complete', 100.0)
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__pie-slice"'));
        self::assertStringContainsString('class="atelier-chart__pie-label">Complete</text>', $svg);
        self::assertGreaterThanOrEqual(2, substr_count($svg, ' A '));
    }

    #[Test]
    public function rendersPlotPointsAgainstTwoNumericAxes(): void
    {
        $chart = Chart::scatter()
            ->axes('Age', 'Spend')
            ->series('New', [['x' => 20, 'y' => 80], ['x' => 35, 'y' => 55]])
            ->series('Returning', [['x' => 50, 'y' => 70]])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::dark());

        self::assertSame(3, substr_count($svg, 'class="atelier-chart__plot-point"'));
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__axis-label"'));
        self::assertStringContainsString('data-series="New" data-x="20" data-y="80" data-size="1"', $svg);
    }

    #[Test]
    public function rendersBubbleAreasFromPointSizes(): void
    {
        $chart = Chart::bubble()
            ->series('Markets', [
                ['x' => 20, 'y' => 80, 'size' => 25],
                ['x' => 35, 'y' => 55, 'size' => 400],
            ])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::warm());

        self::assertSame(2, substr_count($svg, 'class="atelier-chart__bubble-point"'));
        self::assertStringContainsString('r="6.75"', $svg);
        self::assertStringContainsString('r="27"', $svg);
        self::assertStringContainsString('data-size="400"', $svg);
    }

    #[Test]
    public function rendersVerticalStackedSegmentsAndLabels(): void
    {
        $chart = Chart::stackedBar()
            ->showValues()
            ->series('Product', ['Q1' => 40, 'Q2' => 50])
            ->series('Services', ['Q1' => 20, 'Q2' => 30])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(4, substr_count($svg, 'class="atelier-chart__stacked-segment"'));
        self::assertStringContainsString('data-series="Services" data-category="Q2" data-value="30"', $svg);
        self::assertStringContainsString('class="atelier-chart__stacked-value">40</text>', $svg);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__category-label"'));
    }

    #[Test]
    public function rendersHorizontalStackedSegments(): void
    {
        $chart = Chart::stackedBar()
            ->horizontal()
            ->series('Done', ['Core' => 40, 'Web' => 30])
            ->series('Next', ['Core' => 20, 'Web' => 35])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::mono());

        self::assertSame(4, substr_count($svg, 'class="atelier-chart__stacked-segment"'));
        self::assertStringContainsString('class="atelier-chart__category-label">Core</text>', $svg);
        self::assertStringContainsString('class="atelier-chart__baseline"', $svg);
    }

    #[Test]
    public function rendersVerticalDivergingBarsAroundZero(): void
    {
        $chart = Chart::divergingBar()
            ->series('2024', ['Jan' => 21, 'Feb' => 10, 'Mar' => 13])
            ->series('2023', ['Jan' => 13, 'Feb' => 16, 'Mar' => 14])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(6, substr_count($svg, 'class="atelier-chart__diverging-bar"'));
        self::assertSame(1, substr_count($svg, 'class="atelier-chart__baseline"'));
        self::assertStringContainsString('data-series="2023" data-category="Feb" data-value="-16"', $svg);
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__category-label"'));
    }

    #[Test]
    public function rendersAHorizontalPopulationPyramid(): void
    {
        $chart = Chart::divergingBar()
            ->horizontal()
            ->showValues()
            ->series('Women', ['0-9' => 18, '10-19' => 22])
            ->series('Men', ['0-9' => 20, '10-19' => 19])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::mono());

        self::assertSame(4, substr_count($svg, 'class="atelier-chart__diverging-bar"'));
        self::assertSame(4, substr_count($svg, 'class="atelier-chart__value-label"'));
        self::assertStringContainsString('class="atelier-chart__category-label">0-9</text>', $svg);
    }

    #[Test]
    public function rendersACompactSparklineWithItsEndpoint(): void
    {
        $chart = new Sparkline([14.0, 18.0, 16.0, 24.0], 'Trend', color: '#123456');

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertStringContainsString('viewBox="0 0 240 64"', $svg);
        self::assertStringContainsString('class="atelier-chart__sparkline-guide"', $svg);
        self::assertStringContainsString('class="atelier-chart__sparkline-area"', $svg);
        self::assertStringContainsString('class="atelier-chart__sparkline" stroke="#123456"', $svg);
        self::assertStringContainsString('class="atelier-chart__sparkline-start"', $svg);
        self::assertStringContainsString('class="atelier-chart__sparkline-end"', $svg);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__sparkline-value"'));
    }

    #[Test]
    public function rendersActivityAsASevenRowIntensityMatrix(): void
    {
        $values = [];

        for ($index = 1; $index <= 15; ++$index) {
            $values['D'.$index] = $index % 5;
        }

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render(Chart::activity()->series('Work', $values)->build(), Theme::default());

        self::assertSame(15, substr_count($svg, 'class="atelier-chart__activity-cell"'));
        self::assertSame(7, substr_count($svg, 'class="atelier-chart__activity-day"'));
        self::assertSame(4, substr_count($svg, 'class="atelier-chart__activity-legend-step"'));
        self::assertStringContainsString('data-series="Work" data-category="D15" data-value="0"', $svg);
    }

    #[Test]
    public function growsActivityCellsIntoTheSpaceTheyHave(): void
    {
        $values = [];

        for ($day = 1; $day <= 63; ++$day) {
            $values[\sprintf('2026-09-%02d', $day)] = $day % 4;
        }

        $svg = self::renderWithLayout(Chart::activity()->series('Commits', $values)->size(720.0, 378.0)->build(), new ChartLayout());

        self::assertSame(1, preg_match('/<rect x="[\d.]+" y="[\d.]+" width="([\d.]+)"[^>]*class="atelier-chart__activity-cell"/', $svg, $cell));
        self::assertGreaterThan(30.0, (float) $cell[1]);

        preg_match_all('/<text x="([\d.]+)"[^>]*class="atelier-chart__activity-period"/', $svg, $periods);
        $positions = array_map(floatval(...), $periods[1]);
        for ($index = 1; $index < \count($positions); ++$index) {
            self::assertGreaterThan(5.6 * 10, $positions[$index] - $positions[$index - 1], 'period labels do not overlap');
        }
    }

    #[Test]
    public function keepsActivityPeriodLabelsOnTheCanvas(): void
    {
        $values = [];
        $day = new \DateTimeImmutable('2026-09-07');

        for ($index = 0; $index < 91; ++$index) {
            $values[$day->modify('+'.$index.' days')->format('Y-m-d')] = $index % 4;
        }

        foreach ([240.0, 320.0, 480.0] as $width) {
            $svg = self::renderWithLayout(Chart::activity()->series('Commits', $values)->size($width, 320.0)->build(), new ChartLayout());

            preg_match_all('/<text x="([\d.]+)"[^>]*class="atelier-chart__activity-period">([^<]+)</', $svg, $periods, \PREG_SET_ORDER);
            self::assertNotSame([], $periods);
            foreach ($periods as [, $x, $label]) {
                self::assertLessThanOrEqual($width, (float) $x + 5.6 * mb_strlen($label), $label.' at '.$width);
            }
        }
    }

    #[Test]
    public function wrapsTheLegendInTheRoomHiddenAxesFree(): void
    {
        $name = str_repeat('x', 40);
        $model = Chart::bar()->size(360.0, 300.0)->series($name, ['a' => 1])->series('B', ['a' => 2])->build();

        self::assertStringContainsString('>'.$name.'</text>', self::renderWithLayout($model, new ChartLayout(axes: false)));

        $this->expectException(InvalidArgumentException::class);
        self::renderWithLayout($model, new ChartLayout());
    }

    #[Test]
    public function measuresTheLegendOfVerticalStackedAndDivergingBarsOnTheirPlot(): void
    {
        $name = str_repeat('x', 50);
        $models = [
            Chart::stackedBar()->vertical()->size(480.0, 300.0)->series($name, ['a' => 1])->series('B', ['a' => 2])->build(),
            Chart::divergingBar()->size(480.0, 300.0)->series($name, ['a' => 1])->series('B', ['a' => 2])->build(),
        ];

        foreach ($models as $model) {
            self::assertStringContainsString('>'.$name.'</text>', self::renderWithLayout($model, new ChartLayout()));
        }
    }

    #[Test]
    public function placesTheActivityKeyUnderTheGrid(): void
    {
        $values = [];

        for ($day = 1; $day <= 21; ++$day) {
            $values['D'.$day] = $day % 3;
        }

        $svg = self::renderWithLayout(Chart::activity()->series('Work', $values)->size(720.0, 600.0)->build(), new ChartLayout());

        preg_match_all('/<rect x="([\d.]+)" y="([\d.]+)" width="([\d.]+)"[^>]*class="atelier-chart__activity-cell"/', $svg, $cells);
        $gridRight = max(array_map(static fn (string $x, string $width): float => (float) $x + (float) $width, $cells[1], $cells[3]));
        $gridBottom = max(array_map(static fn (string $y, string $width): float => (float) $y + (float) $width, $cells[2], $cells[3]));
        self::assertSame(1, preg_match('/<text x="([\d.]+)" y="([\d.]+)"[^>]*text-anchor="start"[^>]*class="atelier-chart__activity-legend-label">More/', $svg, $more));

        self::assertEqualsWithDelta($gridBottom + 27.0, (float) $more[2], 0.01);
        self::assertLessThan($gridRight, (float) $more[1]);
    }

    #[Test]
    public function rendersZeroActivityWithoutDividingByZero(): void
    {
        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render(Chart::activity()->series('Work', ['Mon' => 0])->build(), Theme::mono());

        self::assertStringContainsString('class="atelier-chart__activity-cell"', $svg);
        self::assertStringNotContainsString('NAN', strtoupper($svg));
    }

    #[Test]
    public function rendersAStyledActivityStrip(): void
    {
        $chart = Chart::activity()
            ->strip()
            ->summary('99.9% available')
            ->series('Availability', [
                'Yesterday' => ['value' => 1, 'color' => '#22c55e', 'label' => 'Available'],
                'Incident' => ['value' => 1, 'color' => '#ef4444', 'label' => 'Unavailable'],
                'Today' => ['value' => 1, 'color' => '#22c55e', 'label' => 'Available'],
            ])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertSame(3, substr_count($svg, 'atelier-chart__activity-cell--strip'));
        self::assertStringContainsString('class="atelier-chart__activity-current">Available</text>', $svg);
        self::assertStringContainsString('class="atelier-chart__activity-summary">99.9% available</text>', $svg);
        self::assertStringContainsString('data-category="Incident" data-value="1" data-label="Unavailable"', $svg);
        self::assertStringNotContainsString('data-status=', $svg);
    }

    #[Test]
    public function rendersProportionalSegmentsInInputOrder(): void
    {
        $chart = Chart::strip()->size(720, 240)
            ->segment(weight: 12, label: 'Production', color: '#06bfa8')
            ->segment(weight: 3, label: 'Pause', color: '#f4a34b')
            ->segment(weight: 9, label: 'Production', color: '#06bfa8')
            ->build();
        $svg = self::renderWithHooks($chart);
        $xml = new \SimpleXMLElement($svg);
        $segments = $xml->xpath('//*[@class="atelier-chart__strip-segment"]');
        self::assertCount(3, $segments);
        self::assertSame(['Production', 'Pause', 'Production'], array_map(static fn ($node): string => (string) $node['data-label'], $segments));
        self::assertSame('12', (string) $segments[0]['data-weight']);
        self::assertSame('0.125', (string) $segments[1]['data-ratio']);
        self::assertEqualsWithDelta(334, (float) $segments[0]['width'], 0.001);
        self::assertEqualsWithDelta(83.5, (float) $segments[1]['width'], 0.001);
        self::assertEqualsWithDelta(360, (float) $segments[1]['x'], 0.001);
        self::assertEqualsWithDelta(694, (float) $segments[2]['x'] + (float) $segments[2]['width'], 0.001);
        self::assertSame(2, substr_count($svg, 'class="atelier-chart__strip-legend-label"'));
        self::assertStringNotContainsString('available', $svg);
        self::assertStringNotContainsString('data-state=', $svg);
        self::assertStringNotContainsString('data-duration=', $svg);
    }

    #[Test]
    public function assignsPaletteColorsByLabelAndPreservesExplicitOverrides(): void
    {
        $svg = self::renderWithHooks(Chart::strip()
            ->segment(1, 'A')->segment(2, 'B')->segment(3, 'A')->segment(1, 'A', '#ff0000')
            ->build(), Theme::mono());
        $xml = new \SimpleXMLElement($svg);
        $segments = $xml->xpath('//*[@class="atelier-chart__strip-segment"]');
        self::assertSame(Theme::mono()->colorAt(0), (string) $segments[0]['fill']);
        self::assertSame(Theme::mono()->colorAt(1), (string) $segments[1]['fill']);
        self::assertSame((string) $segments[0]['fill'], (string) $segments[2]['fill']);
        self::assertSame('#ff0000', (string) $segments[3]['fill']);
        self::assertSame(3, substr_count($svg, 'class="atelier-chart__strip-legend-label"'));
    }

    #[Test]
    public function omitsTheStripLegendOnRequest(): void
    {
        $svg = self::renderWithHooks(Chart::strip()->withoutLegend()->segment(1, 'A')->build());
        self::assertStringNotContainsString('atelier-chart__strip-legend', $svg);
        self::assertStringContainsString('data-weight="1"', $svg);
    }

    #[Test]
    public function wrapsTheStripLegendOnNarrowCanvases(): void
    {
        $builder = Chart::strip()->size(320, 240);
        foreach (['A', 'B', 'C'] as $label) {
            $builder->segment(1, $label);
        }
        $xml = new \SimpleXMLElement(self::renderWithHooks($builder->build()));
        $labels = $xml->xpath('//*[@class="atelier-chart__strip-legend-label"]');
        self::assertCount(3, $labels);
        self::assertEqualsWithDelta(22, (float) $labels[1]['y'] - (float) $labels[0]['y'], 0.001);
        self::assertLessThan(240, (float) $labels[2]['y']);
    }

    #[Test]
    public function rejectsAStripLegendThatIsTooTall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::renderWithHooks(Chart::strip()->size(320, 160)->segment(1, 'A')->segment(1, 'B')->segment(1, 'C')->build());
    }

    #[Test]
    public function preservesSmallWeightsAndScaleInvariance(): void
    {
        $render = static fn (float $scale): string => self::renderWithHooks(Chart::strip()->withoutLegend()
            ->segment(0.001 * $scale, 'Small')->segment(0.999 * $scale, 'Large')->build());
        $one = new \SimpleXMLElement($render(1));
        $many = new \SimpleXMLElement($render(1000));
        $first = $one->xpath('//*[@class="atelier-chart__strip-segment"]')[0];
        $scaled = $many->xpath('//*[@class="atelier-chart__strip-segment"]')[0];
        self::assertEqualsWithDelta(0.668, (float) $first['width'], 0.001);
        self::assertEqualsWithDelta((float) $first['width'], (float) $scaled['width'], 0.001);
    }

    #[Test]
    public function formatsLargeValueLabelsCompactly(): void
    {
        $chart = Chart::bar()
            ->series('Revenue', ['Total' => 1_200_000])
            ->build();

        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($chart, Theme::default());

        self::assertStringContainsString('class="atelier-chart__value-label">1.2M</text>', $svg);
    }

    #[Test]
    public function rejectsAnUnknownChartModel(): void
    {
        $model = new class implements ChartModel {
            public function width(): float
            {
                return 100.0;
            }

            public function height(): float
            {
                return 100.0;
            }

            public function title(): string
            {
                return 'Unknown';
            }

            public function description(): ?string
            {
                return null;
            }
        };

        $this->expectException(InvalidArgumentException::class);

        (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true)))->render($model, Theme::default());
    }

    #[Test]
    public function hidesTheVisibleTitleAndKeepsTheAccessibleName(): void
    {
        $models = [
            Chart::bar()->title('Revenue')->series('A', ['Q1' => 1, 'Q2' => 2])->build(),
            Chart::pie()->title('Revenue')->slice('A', 1)->slice('B', 2)->build(),
            Chart::gauge(40)->title('Revenue')->build(),
            Chart::strip()->title('Revenue')->segment(1, 'A')->build(),
            Chart::activity()->title('Revenue')->series('C', ['a' => 1, 'b' => 2])->build(),
            Chart::scatter()->title('Revenue')->series('S', [['x' => 1, 'y' => 2]])->build(),
        ];

        foreach ($models as $model) {
            $shown = self::renderWithLayout($model, new ChartLayout());
            $hidden = self::renderWithLayout($model, new ChartLayout(title: false));

            self::assertStringContainsString('>Revenue</text>', $shown, $model::class);
            self::assertStringNotContainsString('>Revenue</text>', $hidden, $model::class);
            self::assertStringContainsString('<title>Revenue</title>', $hidden, $model::class);
        }
    }

    #[Test]
    public function hidesTheLegendOfEveryFamily(): void
    {
        $models = [
            Chart::bar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->build(),
            Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->series('B', ['a' => 2, 'b' => 1, 'c' => 3])->build(),
            Chart::stackedBar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->build(),
            Chart::divergingBar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->build(),
            Chart::pie()->slice('Search', 1)->slice('Direct', 2)->build(),
            Chart::donut()->slice('Search', 1)->slice('Direct', 2)->size(400.0, 420.0)->build(),
            Chart::strip()->segment(1, 'On')->segment(1, 'Off')->build(),
            Chart::scatter()->series('S', [['x' => 1, 'y' => 2]])->series('T', [['x' => 2, 'y' => 1]])->build(),
            Chart::gauge(40)->series('Previous', 30)->build(),
        ];

        foreach ($models as $model) {
            self::assertMatchesRegularExpression('/legend|pie-label|gauge-series-label/', self::renderWithLayout($model, new ChartLayout()), $model::class);
            $hidden = self::renderWithLayout($model, new ChartLayout(legend: false));
            self::assertDoesNotMatchRegularExpression('/legend|pie-label|pie-value|gauge-series-label/', $hidden, $model::class);
        }
    }

    #[Test]
    public function hidesTheNumericAxesAndKeepsCategoriesAndBaseline(): void
    {
        $bar = self::renderWithLayout(Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 2])->build(), new ChartLayout(axes: false));
        self::assertStringNotContainsString('tick-label', $bar);
        self::assertStringNotContainsString('grid-line', $bar);
        self::assertStringContainsString('atelier-chart__category-label', $bar);
        self::assertStringContainsString('atelier-chart__baseline', $bar);

        $models = [
            Chart::stackedBar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->horizontal()->build(),
            Chart::divergingBar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->build(),
            Chart::scatter()->axes('Age', 'Spend')->series('S', [['x' => 1, 'y' => 2]])->build(),
            Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(),
            Chart::gauge(40)->build(),
        ];

        foreach ($models as $model) {
            self::assertMatchesRegularExpression('/tick-label|axis-label|radar-level|gauge-bound/', self::renderWithLayout($model, new ChartLayout()), $model::class);
            self::assertDoesNotMatchRegularExpression('/tick-label|grid-line|axis-label|radar-grid|radar-level|gauge-bound/', self::renderWithLayout($model, new ChartLayout(axes: false)), $model::class);
        }
    }

    #[Test]
    public function hidesTheActivityKeyWithTheLegend(): void
    {
        $model = Chart::activity()->series('C', ['a' => 1, 'b' => 2, 'c' => 0])->build();

        self::assertStringContainsString('activity-legend-step', self::renderWithLayout($model, new ChartLayout()));
        self::assertStringNotContainsString('activity-legend', self::renderWithLayout($model, new ChartLayout(legend: false)));
    }

    #[Test]
    public function placesTheActivityKeyAboveTheGrid(): void
    {
        $values = [];
        for ($day = 1; $day <= 21; ++$day) {
            $values['D'.$day] = $day % 3;
        }

        $svg = self::renderWithLayout(Chart::activity()->series('Work', $values)->size(720.0, 600.0)->build(), new ChartLayout(legend: LegendPosition::Top));

        preg_match_all('/<rect x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__activity-cell"/', $svg, $cells);
        $gridTop = min(array_map(floatval(...), $cells[1]));
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__activity-period"/', $svg, $period));
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__activity-legend-label">More/', $svg, $more));
        preg_match_all('/<rect x="[\d.]+" y="([\d.]+)" width="13" height="13"[^>]*class="atelier-chart__activity-legend-step"/', $svg, $steps);

        self::assertEqualsWithDelta($gridTop - 11.0, (float) $period[1], 0.01);
        self::assertLessThan((float) $period[1] - 9.0, max(array_map(floatval(...), $steps[1])) + 13.0, 'the steps end above the period labels');
        self::assertLessThan($gridTop, (float) $more[1]);
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__title"/', $svg, $title));
        self::assertLessThan(min(array_map(floatval(...), $steps[1])), (float) $title[1], 'the title stays above the key');
    }

    #[Test]
    public function putsABottomLegendBetweenTheCategoryRowAndABottomTitle(): void
    {
        $model = Chart::bar()->title('Revenue')->series('A', ['Q1' => 10, 'Q2' => 20])->series('B', ['Q1' => 15, 'Q2' => 5])->build();
        $svg = self::renderWithLayout($model, new ChartLayout(title: TitlePosition::Bottom, legend: LegendPosition::Bottom));
        $baseline = static function (string $class) use ($svg): float {
            self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__'.$class.'"/', $svg, $match), $class);

            return (float) $match[1];
        };
        self::assertSame(1, preg_match('/<rect x="[\d.]+" y="([\d.]+)" width="[\d.]+" height="([\d.]+)"[^>]*class="atelier-chart__bar"/', $svg, $bar));

        self::assertLessThan($baseline('category-label'), (float) $bar[1] + (float) $bar[2], 'the plot ends above the category row');
        self::assertGreaterThanOrEqual($baseline('category-label') + 11.0, $baseline('legend-label') - 8.0, 'the legend clears the category labels');
        self::assertGreaterThanOrEqual($baseline('legend-label') + 11.0, $baseline('title') - 13.0, 'the title clears the legend');
        self::assertLessThanOrEqual($model->height(), $baseline('title') + 5.0);
    }

    #[Test]
    public function keepsTheAxisNameOfAScatterAboveABottomTitle(): void
    {
        $model = Chart::scatter()->title('Spread')->axes('Effort', 'Impact')->series('A', [['x' => 1, 'y' => 2], ['x' => 4, 'y' => 6]])->build();
        $svg = self::renderWithLayout($model, new ChartLayout(title: TitlePosition::Bottom));

        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__axis-label">Effort/', $svg, $axisName));
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__title"/', $svg, $title));
        self::assertGreaterThan((float) $axisName[1] + 13.0, (float) $title[1]);
    }

    #[Test]
    public function rendersEveryFamilyWithAPaddingOfZero(): void
    {
        $zero = new ChartLayout(padding: Insets::zero());
        $models = [
            Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 2])->series('B', ['Q1' => 2, 'Q2' => 1])->build(),
            Chart::stackedBar()->horizontal()->series('A', ['Q1' => 1, 'Q2' => 2])->series('B', ['Q1' => 2, 'Q2' => 1])->build(),
            Chart::divergingBar()->series('A', ['Q1' => 1])->series('B', ['Q1' => 2])->build(),
            Chart::scatter()->series('A', [['x' => 1, 'y' => 2]])->build(),
            Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(),
            Chart::pie()->slice('A', 1)->slice('B', 2)->build(),
            Chart::strip()->segment(1, 'A')->segment(2, 'B')->build(),
            Chart::gauge(60.0)->build(),
            Chart::activity()->series('A', ['a' => 1, 'b' => 2])->build(),
            Chart::activity()->strip()->series('A', ['a' => 1, 'b' => 2])->build(),
        ];

        foreach ($models as $model) {
            self::assertStringContainsString('</svg>', self::renderWithLayout($model, $zero), $model::class);
        }

        $bar = self::renderWithLayout($models[0], new ChartLayout(title: false, legend: false, axes: false, padding: Insets::zero()));
        self::assertStringContainsString('<line x1="0" y1="', $bar, 'the baseline starts at the canvas edge');
        self::assertMatchesRegularExpression('/<line x1="0" y1="[\d.]+" x2="720" /', $bar, 'and ends at the other one');
    }

    #[Test]
    public function keepsTheCategoryRowInsideAPaddingOfZero(): void
    {
        $model = Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 3, 'Q3' => 2])->series('B', ['Q1' => 2, 'Q2' => 1, 'Q3' => 4])->size(480.0, 300.0)->build();
        $svg = self::renderWithLayout($model, new ChartLayout(padding: Insets::zero()));

        preg_match_all('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__category-label"/', $svg, $rows);
        self::assertCount(3, $rows[1]);
        self::assertEqualsWithDelta(300.0 - FrameBuilder::LABEL_DESCENT, (float) $rows[1][0], 0.01, 'the descent of the labels ends on the canvas edge');
    }

    #[Test]
    public function keepsEveryRowBandAndPointOnTheCanvasWithASmallPadding(): void
    {
        $models = [
            Chart::bar()->title('Title')->showValues()->series('A', ['Q1' => -3, 'Q2' => 3])->series('B', ['Q1' => 2, 'Q2' => 4])->build(),
            Chart::stackedBar()->horizontal()->title('Title')->series('A', ['Q1' => 3, 'Q2' => 5])->series('B', ['Q1' => 2, 'Q2' => 4])->build(),
            Chart::divergingBar()->showValues()->title('Title')->series('A', ['Q1' => 3, 'Q2' => 5])->series('B', ['Q1' => 2, 'Q2' => 4])->build(),
            Chart::scatter()->title('Title')->axes('Effort', 'Impact')->series('A', [['x' => 0, 'y' => 0], ['x' => 8, 'y' => 6]])->series('B', [['x' => 2, 'y' => 5]])->build(),
            Chart::radar()->title('Title')->series('A', ['a' => 3, 'b' => 5, 'c' => 4, 'd' => 2])->series('B', ['a' => 2, 'b' => 4, 'c' => 5, 'd' => 4])->build(),
            Chart::pie()->title('Title')->size(480.0, 300.0)->slice('Alpha', 3)->slice('Beta', 5)->slice('Gamma', 2)->build(),
            Chart::donut()->title('Title')->size(720.0, 420.0)->slice('Alpha', 3)->slice('Beta', 5)->slice('Gamma', 2)->build(),
            Chart::strip()->title('Title')->size(480.0, 200.0)->segment(12, 'A')->segment(3, 'B')->segment(5, 'C')->build(),
            Chart::gauge(60.0)->title('Title')->size(480.0, 280.0)->series('A', 60.0)->series('B', 30.0)->build(),
            Chart::activity()->title('Title')->series('A', array_combine(array_map(static fn (int $day): string => 'Day '.$day, range(1, 84)), array_map(static fn (int $day): float => (float) ($day % 4), range(1, 84))))->build(),
            Chart::activity()->strip()->title('Title')->summary('99%')->size(480.0, 180.0)->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(),
        ];
        $layouts = [];
        foreach ([TitlePosition::Top, TitlePosition::Bottom, false] as $title) {
            foreach ([LegendPosition::Auto, LegendPosition::Top, LegendPosition::Bottom, LegendPosition::Right] as $legend) {
                foreach ([true, false] as $axes) {
                    foreach ([Insets::zero(), Insets::all(2.0)] as $padding) {
                        $layouts[] = new ChartLayout($title, $legend, $axes, null, $padding);
                    }
                }
            }
        }

        foreach ($models as $model) {
            foreach ($layouts as $layout) {
                $document = new \DOMDocument();
                $document->loadXML(self::renderWithLayout($model, $layout));
                $where = static fn (string $what): string => $model::class.' '.$layout->title?->value.'/'.$layout->legend?->value.($layout->axes ? '' : ' without axes').' '.$what;
                foreach ($document->getElementsByTagName('text') as $text) {
                    $size = (float) ($text->getAttribute('font-size') ?: ($text->parentNode instanceof \DOMElement ? $text->parentNode->getAttribute('font-size') : ''));
                    $y = (float) $text->getAttribute('y');
                    self::assertGreaterThanOrEqual(0.0, $y - 0.72 * $size, $where($text->textContent));
                    self::assertLessThanOrEqual($model->height(), $y + 0.22 * $size, $where($text->textContent));
                }
                foreach ($document->getElementsByTagName('circle') as $circle) {
                    $reach = (float) $circle->getAttribute('r') + (float) $circle->getAttribute('stroke-width') / 2.0;
                    $cx = (float) $circle->getAttribute('cx');
                    $cy = (float) $circle->getAttribute('cy');
                    self::assertGreaterThanOrEqual(-0.01, min($cx - $reach, $cy - $reach), $where('point'));
                    self::assertLessThanOrEqual(0.01, max($cx + $reach - $model->width(), $cy + $reach - $model->height()), $where('point'));
                }
                foreach ($document->getElementsByTagName('rect') as $rect) {
                    self::assertLessThanOrEqual($model->height() + 0.01, (float) $rect->getAttribute('y') + (float) $rect->getAttribute('height'), $where('rect'));
                }
            }
        }
    }

    #[Test]
    public function runsThePieRowsPastThePlotIntoThePadding(): void
    {
        $model = Chart::pie()->size(480.0, 300.0)->slice('Alpha', 3)->slice('Beta', 5)->slice('Gamma', 2)->build();

        self::assertMatchesRegularExpression('/<text x="463" y="[\d.]+"[^>]*class="atelier-chart__pie-value"/', self::renderWithLayout($model, new ChartLayout()), '9 px past the plot, 17 px from the edge');
        self::assertMatchesRegularExpression('/<text x="449" y="[\d.]+"[^>]*class="atelier-chart__pie-value"/', self::renderWithLayout($model, new ChartLayout(padding: new Insets(10.0, 40.0, 10.0, 40.0))));
        self::assertMatchesRegularExpression('/<text x="480" y="[\d.]+"[^>]*class="atelier-chart__pie-value"/', self::renderWithLayout($model, new ChartLayout(padding: Insets::zero())), 'a padding of 0 is raised to the overhang');
    }

    #[Test]
    public function rendersAPaddingEqualToTheFamilyEdgesAsNoPadding(): void
    {
        $edges = new Insets(12.0, 26.0, 26.0, 26.0);
        $models = [
            [Chart::bar()->title('Title')->series('A', ['Q1' => -3, 'Q2' => 3])->series('B', ['Q1' => 2, 'Q2' => 4])->build(), $edges],
            [Chart::line()->title('Title')->series('A', ['Q1' => 1, 'Q2' => 3])->series('B', ['Q1' => 2, 'Q2' => 4])->build(), $edges],
            [Chart::stackedBar()->horizontal()->title('Title')->series('A', ['Q1' => 3, 'Q2' => 5])->series('B', ['Q1' => 2, 'Q2' => 4])->build(), $edges],
            [Chart::divergingBar()->title('Title')->series('A', ['Q1' => 3, 'Q2' => 5])->series('B', ['Q1' => 2, 'Q2' => 4])->build(), $edges],
            [Chart::scatter()->title('Title')->axes('Effort', 'Impact')->series('A', [['x' => 0, 'y' => 0], ['x' => 8, 'y' => 6]])->series('B', [['x' => 2, 'y' => 5]])->build(), $edges],
            [Chart::bubble()->title('Title')->series('A', [['x' => 0, 'y' => 0, 'size' => 50], ['x' => 10, 'y' => 10, 'size' => 200]])->series('B', [['x' => 4, 'y' => 4, 'size' => 80]])->build(), $edges],
            [Chart::radar()->title('Title')->series('A', ['a' => 3, 'b' => 5, 'c' => 4])->series('B', ['a' => 2, 'b' => 4, 'c' => 5])->build(), $edges],
            [Chart::pie()->title('Title')->size(480.0, 300.0)->slice('Alpha', 3)->slice('Beta', 5)->slice('Gamma', 2)->build(), $edges],
            [Chart::donut()->title('Title')->size(720.0, 420.0)->slice('Alpha', 3)->slice('Beta', 5)->slice('Gamma', 2)->build(), $edges],
            [Chart::strip()->title('Title')->segment(12, 'A')->segment(3, 'B')->build(), $edges],
            [Chart::activity()->title('Title')->series('A', array_combine(array_map(static fn (int $day): string => 'Day '.$day, range(1, 84)), array_map(static fn (int $day): float => (float) ($day % 4), range(1, 84))))->build(), $edges],
            [Chart::activity()->strip()->title('Title')->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(), $edges],
            [Chart::gauge(60.0)->title('Title')->series('A', 60.0)->series('B', 30.0)->build(), new Insets(12.0, 26.0, 13.0, 26.0)],
        ];

        foreach ($models as [$model, $padding]) {
            foreach ([TitlePosition::Top, TitlePosition::Bottom, false] as $title) {
                foreach ([LegendPosition::Auto, LegendPosition::Top, LegendPosition::Bottom, LegendPosition::Right, false] as $legend) {
                    foreach ([true, false] as $axes) {
                        self::assertSame(
                            self::renderWithLayout($model, new ChartLayout($title, $legend, $axes)),
                            self::renderWithLayout($model, new ChartLayout($title, $legend, $axes, null, $padding)),
                            $model::class.' '.var_export($title, true).' '.var_export($legend, true).' '.var_export($axes, true),
                        );
                    }
                }
            }
        }
    }

    #[Test]
    public function namesThePaddingWhenItLeavesTooLittleRoom(): void
    {
        $model = Chart::bar()->series('A', ['Q1' => 1])->size(320.0, 240.0)->build();

        try {
            self::renderWithLayout($model, new ChartLayout(padding: Insets::all(100.0)));
            self::fail('Expected a sizing error.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringEndsWith('reduce the number of series, or reduce its padding.', $exception->getMessage());
        }

        $this->expectExceptionMessage('The radar chart is too small for its legend and axes. Increase its size or reduce its series, or reduce its padding.');
        self::renderWithLayout(Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(), new ChartLayout(padding: Insets::all(170.0)));
    }

    #[Test]
    public function ignoresALegendPositionTheFamilyHasNoPlaceFor(): void
    {
        $models = [
            Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 2])->series('B', ['Q1' => 2, 'Q2' => 1])->build(),
            Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->series('B', ['a' => 2, 'b' => 1, 'c' => 3])->build(),
            Chart::strip()->segment(1, 'A')->segment(2, 'B')->build(),
            Chart::gauge(60.0)->series('B', 30.0)->build(),
            Chart::activity()->series('A', ['a' => 1, 'b' => 2])->build(),
        ];

        foreach ($models as $model) {
            self::assertSame(self::renderWithLayout($model, new ChartLayout()), self::renderWithLayout($model, new ChartLayout(legend: LegendPosition::Right)), $model::class);
        }
    }

    #[Test]
    public function placesThePieLegendWhereTheLayoutAsks(): void
    {
        $labels = static function (string $svg): array {
            preg_match_all('/<text x="([\d.]+)" y="([\d.]+)"[^>]*class="atelier-chart__pie-label"/', $svg, $match);

            return [array_map(floatval(...), $match[1]), array_map(floatval(...), $match[2])];
        };
        $center = static function (string $svg): array {
            self::assertSame(1, preg_match('/d="M ([\d.]+) ([\d.]+) L/', $svg, $match));

            return [(float) $match[1], (float) $match[2]];
        };
        $narrow = Chart::pie()->size(360.0, 320.0)->slice('Alpha', 1)->slice('Beta', 2)->slice('Gamma', 3)->build();
        $wide = Chart::pie()->size(720.0, 420.0)->slice('Alpha', 1)->slice('Beta', 2)->slice('Gamma', 3)->build();

        $right = self::renderWithLayout($narrow, new ChartLayout(legend: LegendPosition::Right));
        [$xs] = $labels($right);
        self::assertGreaterThan($center($right)[0], min($xs), 'a column right of the disc');
        self::assertMatchesRegularExpression('/<text x="33[0-4](\.\d+)?" y="[\d.]+"[^>]*class="atelier-chart__pie-value"/', $right, 'the values end at the right padding');

        $under = self::renderWithLayout($wide, new ChartLayout(legend: LegendPosition::Bottom));
        self::assertGreaterThan($center($under)[1], min($labels($under)[1]), 'rows under the disc');

        $above = self::renderWithLayout($wide, new ChartLayout(legend: LegendPosition::Top));
        self::assertLessThan($center($above)[1], max($labels($above)[1]), 'rows above the disc');
        self::assertSame(self::renderWithLayout($wide, new ChartLayout()), self::renderWithLayout($wide, new ChartLayout(legend: LegendPosition::Right)));
    }

    #[Test]
    public function placesTheStripLegendAboveTheStrip(): void
    {
        $model = Chart::strip()->title('Uptime')->segment(1, 'Up')->segment(2, 'Down')->build();
        $svg = self::renderWithLayout($model, new ChartLayout(legend: LegendPosition::Top));

        self::assertSame(1, preg_match('/<rect x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__strip-segment"/', $svg, $segment));
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__strip-legend-label"/', $svg, $label));
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__title"/', $svg, $title));
        self::assertLessThan((float) $segment[1] - 10.0, (float) $label[1]);
        self::assertGreaterThan((float) $title[1] + 10.0, (float) $label[1] - 8.0);
    }

    #[Test]
    public function givesTheRoomOfHiddenPartsToThePlot(): void
    {
        $model = Chart::bar()->title('Revenue')->series('A', ['Q1' => 10, 'Q2' => 20])->series('B', ['Q1' => 15, 'Q2' => 5])->build();
        $firstBar = static function (string $svg): array {
            self::assertSame(1, preg_match('/<rect x="([\d.]+)" y="([\d.]+)" width="[\d.]+" height="([\d.]+)"[^>]*class="atelier-chart__bar"/', $svg, $match));

            return [(float) $match[1], (float) $match[3]];
        };

        [$x, $height] = $firstBar(self::renderWithLayout($model, new ChartLayout()));
        [$bareX, $bareHeight] = $firstBar(self::renderWithLayout($model, new ChartLayout(title: false, legend: false, axes: false)));

        self::assertLessThan($x, $bareX, 'the bars move into the scale margin');
        self::assertGreaterThan($height, $bareHeight, 'the bars grow into the title and legend rows');
    }

    #[Test]
    public function keepsTheRadarTitleAndLegendInPlaceWhenTheAxesAreHidden(): void
    {
        $model = Chart::radar()->title('Profile')->series('A', ['a' => 3, 'b' => 5, 'c' => 4])->series('B', ['a' => 2, 'b' => 4, 'c' => 5])->build();
        $positions = static function (string $svg): array {
            self::assertSame(1, preg_match('/<text x="([\d.]+)"[^>]*class="atelier-chart__title"/', $svg, $title));
            self::assertSame(1, preg_match('/<rect x="([\d.]+)"[^>]*class="atelier-chart__legend-mark"/', $svg, $legend));
            self::assertSame(1, preg_match('/<circle cx="([\d.]+)" cy="([\d.]+)"[^>]*class="atelier-chart__radar-center"/', $svg, $center));

            return [$title[1], $legend[1], $center[1], $center[2]];
        };

        self::assertSame($positions(self::renderWithLayout($model, new ChartLayout())), $positions(self::renderWithLayout($model, new ChartLayout(axes: false))));
    }

    #[Test]
    public function growsTheGaugeIntoEveryHiddenPart(): void
    {
        $model = Chart::gauge(60.0)->title('Load')->series('Previous', 40.0)->size(480.0, 280.0)->build();
        $radius = static function (ChartLayout $layout) use ($model): float {
            self::assertSame(1, preg_match('/d="M [\d.]+ [\d.]+ A ([\d.]+) /', self::renderWithLayout($model, $layout), $arc));

            return (float) $arc[1];
        };
        $shown = $radius(new ChartLayout());

        foreach ([new ChartLayout(title: false), new ChartLayout(legend: false), new ChartLayout(axes: false)] as $layout) {
            self::assertGreaterThan($shown, $radius($layout));
        }
    }

    #[Test]
    public function keepsEveryGaugeArcClearOfTheValueLabel(): void
    {
        $svg = self::renderWithLayout(Chart::gauge(78.0)->unit('%')->label('Overall')->series('Q', 86.0)->series('R', 71.0)->build(), new ChartLayout());

        preg_match_all('/d="M [\d.]+ ([\d.]+) A ([\d.]+) [^"]*"[^>]*class="atelier-chart__gauge-track"[^>]*stroke-width="([\d.]+)"/', $svg, $arcs, \PREG_SET_ORDER);
        self::assertCount(3, $arcs);
        [, $centerY, $innerRadius, $strokeWidth] = array_map(floatval(...), $arcs[2]);
        self::assertSame(1, preg_match('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__gauge-label">78%</', $svg, $label));
        $corner = hypot(0.3 * 28.0 * 3, $centerY - (float) $label[1] + 0.72 * 28.0);

        self::assertLessThanOrEqual($innerRadius - $strokeWidth / 2.0, $corner);
    }

    #[Test]
    public function rejectsAGaugeTooSmallForItsArcs(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The gauge is too small');

        self::renderWithLayout(Chart::gauge(78.0)->unit('%')->label('A')->series('Q', 86.0)->series('R', 71.0)->size(240.0, 160.0)->build(), new ChartLayout());
    }

    #[Test]
    public function centersAGaugeBoundByItsWidth(): void
    {
        $svg = self::renderWithLayout(Chart::gauge(60.0)->size(320.0, 480.0)->build(), new ChartLayout(axes: false));

        self::assertSame(1, preg_match('/d="M [\d.]+ ([\d.]+) A ([\d.]+) [^"]*"[^>]*class="atelier-chart__gauge-track"[^>]*stroke-width="([\d.]+)"/', $svg, $arc));
        [, $centerY, $radius, $strokeWidth] = array_map(floatval(...), $arc);
        $top = $centerY - $radius - $strokeWidth / 2.0;
        $bottom = $centerY + $strokeWidth / 2.0;

        self::assertGreaterThan(51.0 + 10.0, $top, 'the width bounds the arc');
        self::assertEqualsWithDelta($top - 51.0, 467.0 - $bottom, 0.01, 'the arc is centered in its plot');
    }

    #[Test]
    public function growsThePieIntoTheRoomOfItsLegend(): void
    {
        $model = Chart::pie()->title('Share')->slice('A', 3.0)->slice('B', 5.0)->slice('C', 2.0)->size(480.0, 300.0)->build();
        $disc = static function (ChartLayout $layout) use ($model): array {
            self::assertSame(1, preg_match('/ A ([\d.]+) /', self::renderWithLayout($model, $layout), $arc));
            self::assertSame(1, preg_match('/d="M [\d.]+ ([\d.]+) L/', self::renderWithLayout($model, $layout), $center));

            return [(float) $arc[1], (float) $center[1]];
        };

        [$radius, $centerY] = $disc(new ChartLayout());
        [$bareRadius, $bareCenterY] = $disc(new ChartLayout(legend: false));

        self::assertGreaterThan($radius, $bareRadius);
        self::assertEqualsWithDelta((64.0 + 274.0) / 2.0, $bareCenterY, 0.01, 'the disc is centered under the title');
        self::assertEqualsWithDelta(64.0 + $radius, $centerY, 0.01);
    }

    #[Test]
    public function fitsTheLegendColumnOfAWidePieUnderTheTitle(): void
    {
        $builder = Chart::pie()->title('Share')->size(520.0, 298.0);
        foreach (range(1, 8) as $slice) {
            $builder = $builder->slice('S'.$slice, (float) $slice);
        }

        self::assertSame(8, substr_count(self::renderWithLayout($builder->build(), new ChartLayout()), 'class="atelier-chart__pie-label"'));
    }

    #[Test]
    public function centersAStripAtItsThickness(): void
    {
        $strip = static function (ChartModel $model, ChartLayout $layout, string $class): array {
            self::assertSame(1, preg_match('/<rect x="[\d.]+" y="([\d.]+)" width="[\d.]+" height="([\d.]+)"[^>]*class="'.$class.'/', self::renderWithLayout($model, $layout), $rect));

            return [(float) $rect[1], (float) $rect[2]];
        };
        $segments = Chart::strip()->title('Cycle')->segment(1, 'A')->segment(2, 'B')->size(480.0, 300.0)->build();

        [$y, $height] = $strip($segments, new ChartLayout(legend: false), 'atelier-chart__strip-segment');
        [$bareY] = $strip($segments, new ChartLayout(title: false, legend: false), 'atelier-chart__strip-segment');
        self::assertSame(FrameBuilder::STRIP_THICKNESS, $height);
        self::assertEqualsWithDelta((64.0 + 274.0) / 2.0, $y + $height / 2.0, 0.01);
        self::assertEqualsWithDelta($y - FrameBuilder::TITLE_BAND / 2.0, $bareY, 0.01, 'half the title band goes above the strip');

        $values = [];
        for ($hour = 0; 24 > $hour; ++$hour) {
            $values[\sprintf('%02d:00', $hour)] = $hour % 5;
        }
        [$cellY, $cellHeight] = $strip(Chart::activity()->strip()->title('Requests')->series('Requests', $values)->size(480.0, 180.0)->build(), new ChartLayout(), 'atelier-chart__activity-cell');
        self::assertSame(FrameBuilder::STRIP_THICKNESS, $cellHeight, 'the cells take the room under the title');
        self::assertEqualsWithDelta((64.0 + 154.0 - FrameBuilder::CATEGORY_ROW) / 2.0, $cellY + $cellHeight / 2.0, 0.01);
    }

    #[Test]
    public function hidesTheStripLegendThroughTheModelOrTheLayout(): void
    {
        $withoutLegend = self::renderWithLayout(Chart::strip()->withoutLegend()->segment(1, 'A')->build(), new ChartLayout());
        $hiddenByLayout = self::renderWithLayout(Chart::strip()->segment(1, 'A')->build(), new ChartLayout(legend: false));

        self::assertSame($withoutLegend, $hiddenByLayout);
    }

    #[Test]
    public function thinsTheCategoryLabelsOfALongSeriesSoTheyNoLongerOverlap(): void
    {
        $values = [];
        foreach (range(0, 23) as $month) {
            $values[(new \DateTimeImmutable('2025-01-01'))->modify('+'.$month.' months')->format('M Y')] = $month + 1;
        }
        $svg = self::renderWithLayout(Chart::line()->series('Visits', $values)->size(720.0, 420.0)->build(), new ChartLayout());

        preg_match_all('/<text x="([\d.]+)"[^>]*class="atelier-chart__category-label">([^<]+)</', $svg, $labels);
        self::assertSame(['Jan 2025', 'Apr 2025', 'Jul 2025', 'Oct 2025', 'Jan 2026', 'Apr 2026', 'Jul 2026', 'Oct 2026'], $labels[2]);
        foreach (array_keys($labels[1]) as $index) {
            if (0 < $index) {
                // 0.6 em a character at 11 px: a wider estimate than the one that picks the step.
                self::assertGreaterThan(6.6 * 8, (float) $labels[1][$index] - (float) $labels[1][$index - 1]);
            }
        }
        self::assertStringContainsString('Feb 2025 2', $svg, 'a hidden label stays in the data summary');
    }

    #[Test]
    public function drawsEveryCategoryLabelThatFits(): void
    {
        $values = array_combine(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], range(1, 12));
        $model = Chart::bar()->series('A', $values)->size(720.0, 420.0)->build();

        self::assertSame(12, substr_count(self::renderWithLayout($model, new ChartLayout()), 'class="atelier-chart__category-label"'));
    }

    #[Test]
    public function drawsTheCategoryLabelsTheKeysAskFor(): void
    {
        $values = [];
        foreach (range(0, 11) as $month) {
            $values[(new \DateTimeImmutable('2026-01-01'))->modify('+'.$month.' months')->format('M Y')] = $month + 1;
        }
        $model = Chart::bar()->series('A', $values)->size(480.0, 300.0)->build();
        $labels = static function (ChartLayout $layout) use ($model): array {
            preg_match_all('/class="atelier-chart__category-label">([^<]*)</', self::renderWithLayout($model, $layout), $match);

            return $match[1];
        };

        self::assertCount(6, $labels(new ChartLayout()), 'auto halves twelve long labels at 480 px');
        self::assertCount(12, $labels(new ChartLayout(keys: Keys::all())));
        self::assertSame(['Jan 2026', 'Apr 2026', 'Jul 2026', 'Oct 2026'], $labels(new ChartLayout(keys: Keys::every(3))));
        self::assertSame(['2026'], $labels(new ChartLayout(keys: Keys::using(static fn (string $key): ?string => str_starts_with($key, 'Jan') ? substr($key, 4) : null))));
    }

    #[Test]
    public function writesNoTextForAnEmptyLabel(): void
    {
        $model = Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 2, 'Q3' => 3])->build();
        $svg = self::renderWithLayout($model, new ChartLayout(keys: Keys::using(static fn (string $key): string => 'Q2' === $key ? $key : '')));

        self::assertSame(1, substr_count($svg, 'class="atelier-chart__category-label"'));
        self::assertStringNotContainsString('></text>', $svg);
        self::assertStringNotContainsString('"></text', $svg);
    }

    #[Test]
    public function keepsAHiddenCategoryInTheDataAttributesOfItsMarks(): void
    {
        $model = Chart::bar()->series('A', ['Q1' => 1, 'Q2' => 2])->build();
        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true), layout: new ChartLayout(keys: Keys::every(2))))->render($model, Theme::default());

        self::assertStringNotContainsString('category-label">Q2', $svg);
        self::assertStringContainsString('data-category="Q2"', $svg);
        self::assertStringContainsString('Q2 2', $svg, 'and in the data summary');
    }

    #[Test]
    public function appliesTheKeysToEveryCategoryAxis(): void
    {
        $values = array_combine(array_map(static fn (int $day): string => 'Day '.$day, range(1, 12)), range(1, 12));
        $models = [
            Chart::stackedBar()->vertical()->series('A', $values)->series('B', $values)->build(),
            Chart::stackedBar()->horizontal()->series('A', $values)->series('B', $values)->build(),
            Chart::divergingBar()->series('A', $values)->series('B', $values)->build(),
            Chart::divergingBar()->horizontal()->series('A', $values)->series('B', $values)->build(),
            Chart::area()->series('A', $values)->build(),
        ];

        foreach ($models as $model) {
            self::assertSame(4, substr_count(self::renderWithLayout($model, new ChartLayout(keys: Keys::every(3))), 'class="atelier-chart__category-label"'), $model::class);
        }
    }

    #[Test]
    public function thinsTheRowsOfAHorizontalBarChartByTheirHeight(): void
    {
        $values = array_combine(array_map(static fn (int $day): string => 'D'.$day, range(1, 30)), range(1, 30));
        $svg = self::renderWithLayout(Chart::stackedBar()->horizontal()->series('A', $values)->series('B', $values)->size(480.0, 300.0)->build(), new ChartLayout());

        preg_match_all('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__category-label"/', $svg, $rows);
        self::assertCount(10, $rows[1]);
        self::assertGreaterThanOrEqual(14.0, (float) $rows[1][1] - (float) $rows[1][0]);
    }

    #[Test]
    public function appliesTheKeysToTheActivityPeriods(): void
    {
        $values = [];
        for ($day = 0; $day < 84; ++$day) {
            $values[(new \DateTimeImmutable('2026-01-05'))->modify('+'.$day.' days')->format('M j')] = $day % 4;
        }
        $model = Chart::activity()->series('Work', $values)->size(720.0, 300.0)->build();
        $periods = static function (ChartLayout $layout) use ($model): array {
            preg_match_all('/class="atelier-chart__activity-period">([^<]*)</', self::renderWithLayout($model, $layout), $match);

            return $match[1];
        };

        self::assertSame(['Jan 5', 'Jan 19', 'Feb 2', 'Feb 16', 'Mar 2', 'Mar 16'], $periods(new ChartLayout()), 'auto keeps the calendar step');
        self::assertCount(12, $periods(new ChartLayout(keys: Keys::all())));
        self::assertSame(['Jan 5', 'Feb 2', 'Mar 2'], $periods(new ChartLayout(keys: Keys::every(4))));
        self::assertSame(['Feb', 'Mar'], $periods(new ChartLayout(keys: Keys::using(static fn (string $key, int $column): ?string => 0 < $column && 0 === $column % 4 ? substr($key, 0, 3) : null))));
    }

    #[Test]
    public function ignoresTheKeysWhereTheFamilyHasNoCategoryAxis(): void
    {
        $models = [
            Chart::pie()->slice('A', 1)->slice('B', 2)->build(),
            Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(),
            Chart::strip()->segment(1, 'A')->segment(2, 'B')->build(),
            Chart::gauge(60.0)->series('B', 30.0)->build(),
            Chart::scatter()->series('A', [['x' => 1, 'y' => 2], ['x' => 3, 'y' => 4]])->build(),
            Chart::sparkline([1.0, 3.0, 2.0])->build(),
            Chart::activity()->strip()->series('A', ['a' => 1, 'b' => 2, 'c' => 3])->build(),
        ];
        $hidden = new ChartLayout(keys: Keys::using(static fn (): ?string => null));

        foreach ($models as $model) {
            self::assertSame(self::renderWithLayout($model, new ChartLayout()), self::renderWithLayout($model, $hidden), $model::class);
        }
    }

    #[Test]
    public function drawsTheValueLabelsTheLayoutAsksFor(): void
    {
        $values = ['Q1' => 30, 'Q2' => 45, 'Q3' => 38];
        $pairs = [
            [Chart::bar()->showValues(false)->series('A', $values), Chart::bar()->series('A', $values)],
            [Chart::line()->series('A', $values)->series('B', $values), Chart::line()->showValues()->series('A', $values)->series('B', $values)],
            [Chart::area()->series('A', $values), Chart::area()->showValues()->series('A', $values)],
            [Chart::stackedBar()->series('A', $values)->series('B', ['Q1' => 2, 'Q2' => 40, 'Q3' => 9]), Chart::stackedBar()->showValues()->series('A', $values)->series('B', ['Q1' => 2, 'Q2' => 40, 'Q3' => 9])],
            [Chart::stackedBar()->horizontal()->series('A', $values)->series('B', ['Q1' => 2, 'Q2' => 40, 'Q3' => 9]), Chart::stackedBar()->horizontal()->showValues()->series('A', $values)->series('B', ['Q1' => 2, 'Q2' => 40, 'Q3' => 9])],
            [Chart::divergingBar()->series('A', $values)->series('B', $values), Chart::divergingBar()->showValues()->series('A', $values)->series('B', $values)],
            [Chart::divergingBar()->horizontal()->series('A', $values)->series('B', $values), Chart::divergingBar()->horizontal()->showValues()->series('A', $values)->series('B', $values)],
        ];

        foreach ($pairs as [$without, $with]) {
            $without = $without->build();
            $with = $with->build();
            $class = $with::class;

            self::assertSame(self::renderWithLayout($with, new ChartLayout()), self::renderWithLayout($without, new ChartLayout(values: true)), $class);
            self::assertSame(self::renderWithLayout($without, new ChartLayout()), self::renderWithLayout($with, new ChartLayout(values: false)), $class);
        }

        // The stacked thresholds still apply: a 2 unit segment is too thin to hold its label.
        $stacked = self::renderWithLayout($pairs[3][0]->build(), new ChartLayout(values: true));
        self::assertSame(5, substr_count($stacked, 'class="atelier-chart__stacked-value"'));
    }

    #[Test]
    public function keepsTheRadarValueLabelsOfItsModel(): void
    {
        $values = ['a' => 1, 'b' => 2, 'c' => 3];

        foreach ([Chart::radar()->series('A', $values)->build(), Chart::radar()->showValues()->series('A', $values)->build()] as $model) {
            self::assertSame(self::renderWithLayout($model, new ChartLayout()), self::renderWithLayout($model, new ChartLayout(values: !$model->showValues)));
        }
    }

    #[Test]
    public function rendersALayoutSizeAsABuilderSize(): void
    {
        $values = ['Q1' => 3, 'Q2' => 5];
        $activity = array_combine(array_map(static fn (int $day): string => 'Day '.$day, range(1, 28)), array_map(static fn (int $day): float => (float) ($day % 4), range(1, 28)));
        $builders = [
            static fn (): object => Chart::bar()->series('A', $values)->series('B', $values),
            static fn (): object => Chart::radar()->series('A', ['a' => 1, 'b' => 2, 'c' => 3]),
            static fn (): object => Chart::stackedBar()->horizontal()->series('A', $values),
            static fn (): object => Chart::divergingBar()->series('A', $values)->series('B', $values),
            static fn (): object => Chart::scatter()->series('A', [['x' => 1, 'y' => 2], ['x' => 3, 'y' => 4]]),
            static fn (): object => Chart::pie()->slice('A', 1)->slice('B', 2),
            static fn (): object => Chart::gauge(60.0)->series('B', 30.0),
            static fn (): object => Chart::sparkline([1.0, 3.0, 2.0]),
            static fn (): object => Chart::activity()->series('A', $activity),
            static fn (): object => Chart::activity()->strip()->series('A', $activity),
            static fn (): object => Chart::strip()->segment(1, 'A')->segment(2, 'B'),
        ];

        foreach ($builders as $builder) {
            foreach ([[480.0, 320.0], [900.0, 600.0]] as [$width, $height]) {
                $sized = $builder()->size($width, $height)->build();
                self::assertInstanceOf(ChartModel::class, $sized);
                $model = $builder()->build();
                self::assertInstanceOf(ChartModel::class, $model);

                self::assertSame(
                    self::renderWithLayout($sized, new ChartLayout()),
                    self::renderWithLayout($model, new ChartLayout(size: new Size($width, $height))),
                    $model::class,
                );
            }
        }
    }

    #[Test]
    public function rejectsALayoutSizeAsTheBuilderRejectsIt(): void
    {
        $values = ['Q1' => 3, 'Q2' => 5];
        $builders = [
            static fn (): object => Chart::bar()->series('A', $values),
            static fn (): object => Chart::stackedBar()->series('A', $values),
            static fn (): object => Chart::divergingBar()->series('A', $values)->series('B', $values),
            static fn (): object => Chart::bubble()->series('A', [['x' => 1, 'y' => 2, 'size' => 3]]),
            static fn (): object => Chart::donut()->slice('A', 1)->slice('B', 2),
            static fn (): object => Chart::gauge(60.0),
            static fn (): object => Chart::sparkline([1.0, 3.0, 2.0]),
            static fn (): object => Chart::activity()->series('A', $values),
            static fn (): object => Chart::strip()->segment(1, 'A'),
        ];

        foreach ($builders as $builder) {
            $model = $builder()->build();
            self::assertInstanceOf(ChartModel::class, $model);

            try {
                $builder()->size(60.0, 20.0)->build();
                self::fail('Expected the builder to reject the size.');
            } catch (InvalidArgumentException $expected) {
            }

            try {
                self::renderWithLayout($model, new ChartLayout(size: new Size(60.0, 20.0)));
                self::fail('Expected the renderer to reject the size.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($expected->getMessage(), $exception->getMessage(), $model::class);
            }
        }
    }

    #[Test]
    public function turnsStackedAndDivergingBarsAsTheBuilderTurnsThem(): void
    {
        $values = ['Q1' => 3, 'Q2' => 5, 'Q3' => 4];
        $pairs = [
            [Chart::stackedBar()->series('A', $values)->series('B', $values), Chart::stackedBar()->horizontal()->series('A', $values)->series('B', $values)],
            [Chart::stackedBar()->showValues()->series('A', $values)->series('B', $values), Chart::stackedBar()->showValues()->horizontal()->series('A', $values)->series('B', $values)],
            [Chart::divergingBar()->showValues()->series('A', $values)->series('B', $values), Chart::divergingBar()->showValues()->horizontal()->series('A', $values)->series('B', $values)],
        ];

        foreach ($pairs as [$vertical, $horizontal]) {
            $vertical = $vertical->build();
            $horizontal = $horizontal->build();

            self::assertSame(self::renderWithLayout($horizontal, new ChartLayout()), self::renderWithLayout($vertical, new ChartLayout(orientation: BarOrientation::Horizontal)), $vertical::class);
            self::assertSame(self::renderWithLayout($vertical, new ChartLayout()), self::renderWithLayout($horizontal, new ChartLayout(orientation: BarOrientation::Vertical)), $vertical::class);
        }
    }

    #[Test]
    public function turnsGroupedBarsAQuarter(): void
    {
        $model = Chart::bar()
            ->series('2025', ['Q1' => 120, 'Q2' => 180, 'Q3' => 150, 'Q4' => 210])
            ->series('2026', ['Q1' => 140, 'Q2' => 170, 'Q3' => 190, 'Q4' => 240])
            ->size(720.0, 320.0)
            ->build();
        $svg = (new SvgRenderer(options: new SvgRenderOptions(classes: true, dataAttributes: true), layout: new ChartLayout(orientation: BarOrientation::Horizontal)))->render($model, Theme::default());
        $frame = (new FrameBuilder())->horizontalBar(720.0, 320.0, 1);

        preg_match_all('/<rect x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)"[^>]*class="atelier-chart__bar" data-series="([^"]+)" data-category="([^"]+)"/', $svg, $bars, PREG_SET_ORDER);
        self::assertCount(8, $bars);
        foreach ($bars as [, $x, $y, $width, $height]) {
            self::assertEqualsWithDelta($frame->plot->x, (float) $x, 0.01, 'Every bar starts on the zero baseline.');
            self::assertSame($bars[0][4], $height, 'Every bar has the same thickness.');
        }
        // The bars of a category sit one under the other, in series order, in its row.
        self::assertSame(['2025', 'Q1'], [$bars[0][5], $bars[0][6]]);
        self::assertSame(['2026', 'Q1'], [$bars[4][5], $bars[4][6]]);
        self::assertGreaterThan((float) $bars[0][2] + (float) $bars[0][4], (float) $bars[4][2]);
        self::assertLessThan((float) $bars[1][2], (float) $bars[4][2]);
        // Widths follow the values.
        self::assertEqualsWithDelta(240.0 / 120.0, (float) $bars[7][3] / (float) $bars[0][3], 0.01);

        // Categories on the left, ending before the plot, centered on their row.
        preg_match_all('/<text x="([\d.]+)" y="([\d.]+)"[^>]*class="atelier-chart__category-label">([^<]+)</', $svg, $labels, PREG_SET_ORDER);
        self::assertSame(['Q1', 'Q2', 'Q3', 'Q4'], array_column($labels, 3));
        self::assertLessThan($frame->plot->x, (float) $labels[0][1]);
        self::assertStringContainsString('text-anchor="end"', $svg);

        // The value scale along the bottom.
        preg_match_all('/<text x="[\d.]+" y="([\d.]+)"[^>]*class="atelier-chart__tick-label"/', $svg, $ticks);
        self::assertNotEmpty($ticks[1]);
        self::assertSame([(string) $frame->categoryBaseline], array_values(array_unique($ticks[1])));

        // Each value label just past the end of its bar.
        preg_match_all('/<text x="([\d.]+)" y="[\d.]+"[^>]*class="atelier-chart__value-label">([^<]+)</', $svg, $values, PREG_SET_ORDER);
        self::assertSame(['120', '180', '150', '210', '140', '170', '190', '240'], array_column($values, 2));
        foreach ($values as $index => [, $x]) {
            self::assertEqualsWithDelta((float) $bars[$index][1] + (float) $bars[$index][3] + 8.0, (float) $x, 0.01);
        }
    }

    #[Test]
    public function keepsTheValueLabelOfAHorizontalBarInsideThePlot(): void
    {
        $model = Chart::bar()->series('Net', ['A' => 32, 'B' => -18, 'C' => -4])->size(720.0, 320.0)->build();
        $svg = self::renderWithLayout($model, new ChartLayout(orientation: BarOrientation::Horizontal));
        $theme = Theme::default();

        preg_match_all('/<rect x="([\d.]+)" y="[\d.]+" width="([\d.]+)"[^>]*class="atelier-chart__bar"/', $svg, $bars, PREG_SET_ORDER);
        preg_match_all('/<text x="([\d.]+)" y="[\d.]+" fill="([^"]+)"[^>]*text-anchor="(start|end)" class="atelier-chart__value-label">([^<]+)</', $svg, $labels, PREG_SET_ORDER);
        self::assertSame(['32', '-18', '-4'], array_column($labels, 4));

        // A positive label past the end; a negative one before its start when it fits there.
        self::assertSame([(string) ((float) $bars[0][1] + (float) $bars[0][2] + 8.0), $theme->textColor, 'start'], [$labels[0][1], $labels[0][2], $labels[0][3]]);
        self::assertSame([(string) ((float) $bars[2][1] - 8.0), $theme->textColor, 'end'], [$labels[2][1], $labels[2][2], $labels[2][3]]);
        // -18 reaches near the left of the plot: its label goes inside the end of the bar.
        self::assertSame([(string) ((float) $bars[1][1] + 8.0), $theme->backgroundColor, 'start'], [$labels[1][1], $labels[1][2], $labels[1][3]]);
    }

    #[Test]
    public function thinsTheRowsOfHorizontalGroupedBars(): void
    {
        $values = array_combine(array_map(static fn (int $day): string => 'D'.$day, range(1, 30)), range(1, 30));
        $model = Chart::bar()->series('A', $values)->showValues(false)->size(480.0, 300.0)->build();

        self::assertSame(10, substr_count(self::renderWithLayout($model, new ChartLayout(orientation: BarOrientation::Horizontal)), 'class="atelier-chart__category-label"'));
        self::assertSame(3, substr_count(self::renderWithLayout($model, new ChartLayout(keys: Keys::every(10), orientation: BarOrientation::Horizontal)), 'class="atelier-chart__category-label"'));
    }

    #[Test]
    public function rendersALayoutEqualToTheModelAsNoLayout(): void
    {
        $values = ['Q1' => 3, 'Q2' => -5];
        $models = [
            [Chart::bar()->series('A', $values)->build(), true, BarOrientation::Vertical],
            [Chart::line()->series('A', $values)->build(), false, BarOrientation::Vertical],
            [Chart::stackedBar()->horizontal()->showValues()->series('A', ['Q1' => 3, 'Q2' => 5])->build(), true, BarOrientation::Horizontal],
            [Chart::divergingBar()->horizontal()->series('A', ['Q1' => 3, 'Q2' => 5])->series('B', ['Q1' => 3, 'Q2' => 5])->build(), false, BarOrientation::Horizontal],
        ];

        foreach ($models as [$model, $values, $orientation]) {
            self::assertSame(
                self::renderWithLayout($model, new ChartLayout()),
                self::renderWithLayout($model, new ChartLayout(values: $values, size: new Size($model->width(), $model->height()), orientation: $orientation)),
                $model::class,
            );
        }
    }

    #[Test]
    public function ignoresTheValuesAndOrientationWhereTheFamilyHasNoSuchPart(): void
    {
        $values = ['Q1' => 3, 'Q2' => 5, 'Q3' => 4];
        $turned = new ChartLayout(orientation: BarOrientation::Horizontal);
        foreach ([Chart::line()->series('A', $values)->build(), Chart::area()->series('A', $values)->build()] as $model) {
            self::assertSame(self::renderWithLayout($model, new ChartLayout()), self::renderWithLayout($model, $turned), $model->kind->name);
        }

        $models = [
            Chart::radar()->series('A', $values)->build(),
            Chart::pie()->slice('A', 1)->slice('B', 2)->build(),
            Chart::scatter()->series('A', [['x' => 1, 'y' => 2], ['x' => 3, 'y' => 4]])->build(),
            Chart::gauge(60.0)->build(),
            Chart::sparkline([1.0, 3.0, 2.0])->build(),
            Chart::strip()->segment(1, 'A')->segment(2, 'B')->build(),
            Chart::activity()->series('A', $values)->build(),
        ];

        foreach ($models as $model) {
            self::assertSame(self::renderWithLayout($model, new ChartLayout()), self::renderWithLayout($model, new ChartLayout(values: true, orientation: BarOrientation::Horizontal)), $model::class);
        }
    }

    private static function renderWithLayout(ChartModel $model, ChartLayout $layout): string
    {
        return (new SvgRenderer(options: new SvgRenderOptions(classes: true), layout: $layout))->render($model, Theme::default());
    }

    private static function renderWithHooks(ChartModel $model, ?Theme $theme = null): string
    {
        return Chart::render($model, $theme, options: new SvgRenderOptions(classes: true, dataAttributes: true));
    }

    #[Test]
    public function preservesDataAndAccessibleValuesDespiteHostSerializationPrecision(): void
    {
        $previous = ini_set('serialize_precision', '3');
        try {
            $model = Chart::bar()->series('Measurements', ['Sample' => 1.23456789])->build();
            $svg = Chart::render($model, options: new SvgRenderOptions(dataAttributes: true));
            self::assertStringContainsString('data-value="1.23456789"', $svg);
            self::assertStringContainsString('Sample 1.23456789', $svg);
            self::assertSame('3', ini_get('serialize_precision'));
        } finally {
            if (false !== $previous) {
                ini_set('serialize_precision', $previous);
            }
        }
    }

    #[Test]
    public function keepsBarsAndAreaBaselinesInsideFixedDomainsThatExcludeZero(): void
    {
        foreach ([Chart::bar(), Chart::area()] as $builder) {
            $model = $builder->domain(90.0, 110.0)->series('Level', ['A' => 95, 'B' => 105])->build();
            $svg = Chart::render($model, options: new SvgRenderOptions(classes: true));
            $document = new \DOMDocument();
            self::assertTrue($document->loadXML($svg));
            $xpath = new \DOMXPath($document);
            $bars = $xpath->query('//*[@class="atelier-chart__bar"]');
            self::assertNotFalse($bars);
            foreach ($bars as $bar) {
                self::assertInstanceOf(\DOMElement::class, $bar);
                self::assertLessThanOrEqual($model->height(), (float) $bar->getAttribute('y') + (float) $bar->getAttribute('height'));
            }
            $areas = $xpath->query('//*[@class="atelier-chart__area"]');
            self::assertNotFalse($areas);
            foreach ($areas as $area) {
                self::assertInstanceOf(\DOMElement::class, $area);
                preg_match_all('/[-+]?[0-9]*\.?[0-9]+/', $area->getAttribute('d'), $coordinates);
                foreach ($coordinates[0] as $index => $coordinate) {
                    self::assertGreaterThanOrEqual(0.0, (float) $coordinate);
                    self::assertLessThanOrEqual(0 === $index % 2 ? $model->width() : $model->height(), (float) $coordinate);
                }
            }
        }
    }
}
