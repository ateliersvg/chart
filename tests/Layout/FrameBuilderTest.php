<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\FrameBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FrameBuilder::class)]
#[UsesClass(ChartLayout::class)]
final class FrameBuilderTest extends TestCase
{
    #[Test]
    public function measuresTheCartesianPlotWidth(): void
    {
        $layout = new FrameBuilder();

        self::assertSame($layout->cartesian(720.0, 420.0)->plot->width, $layout->cartesianWidth(720.0));
        self::assertSame($layout->cartesian(720.0, 420.0, layout: new ChartLayout(axes: false))->plot->width, $layout->cartesianWidth(720.0, new ChartLayout(axes: false)));
    }

    #[Test]
    public function reservesMoreTopSpaceForALegend(): void
    {
        $layout = new FrameBuilder();
        $withoutLegend = $layout->cartesian(720.0, 420.0, false);
        $withLegend = $layout->cartesian(720.0, 420.0, true);

        self::assertSame(64.0, $withoutLegend->plot->y);
        self::assertSame(86.0, $withLegend->plot->y);
        self::assertSame(62.0, $withLegend->plot->x);
        self::assertSame(632.0, $withLegend->plot->width);
    }

    #[Test]
    public function reservesSpaceForHorizontalCategoryLabels(): void
    {
        $frame = (new FrameBuilder())->horizontalBar(720.0, 420.0, true);

        self::assertSame(108.0, $frame->plot->x);
        self::assertSame(582.0, $frame->plot->width);
        self::assertSame(362.0, $frame->plot->bottom());
        self::assertSame($frame->plot->width, (new FrameBuilder())->horizontalBarWidth(720.0));
    }

    #[Test]
    public function givesTheTitleBandBackWhenTheTitleIsHidden(): void
    {
        $frame = (new FrameBuilder())->cartesian(720.0, 420.0, 1, new ChartLayout(title: false));

        self::assertSame(56.0, $frame->plot->y);
        self::assertSame(31.0, $frame->legendBaseline);
        self::assertSame(30.0, FrameBuilder::titleOffset(new ChartLayout(title: false)));
        self::assertSame(0.0, FrameBuilder::titleOffset(new ChartLayout()));
    }

    #[Test]
    public function reservesNoLegendRowsWhenTheLegendIsHidden(): void
    {
        $frame = (new FrameBuilder())->cartesian(720.0, 420.0, 3, new ChartLayout(legend: false));

        self::assertSame(64.0, $frame->plot->y);
    }

    #[Test]
    public function givesTheScaleMarginsBackWhenTheAxesAreHidden(): void
    {
        $layout = new FrameBuilder();
        $bare = new ChartLayout(axes: false);

        $categories = $layout->cartesian(720.0, 420.0, 0, $bare);
        self::assertSame(26.0, $categories->plot->x);
        self::assertSame(366.0, $categories->plot->bottom(), 'category labels keep their row');

        self::assertSame(390.0, $layout->cartesian(720.0, 420.0, 0, $bare, numericX: true)->plot->bottom());
        self::assertSame(366.0, $layout->cartesian(720.0, 420.0, 0, numericX: true)->plot->bottom());

        $horizontal = $layout->horizontalBar(720.0, 420.0, 0, $bare);
        self::assertSame(108.0, $horizontal->plot->x, 'category labels keep their column');
        self::assertSame(394.0, $horizontal->plot->bottom(), 'the value row goes, the edge stays');
    }

    #[Test]
    public function cutsTheSameBandsForAChartWithoutSideScales(): void
    {
        $layout = new FrameBuilder();
        $frame = $layout->radial(480.0, 300.0, 1, new ChartLayout());

        self::assertSame(26.0, $frame->plot->x);
        self::assertSame(86.0, $frame->plot->y, 'title, one legend row and the plot gap');
        self::assertSame(274.0, $frame->plot->bottom());
        self::assertSame($layout->radialWidth(480.0), $frame->plot->width);
        self::assertSame(34.0, $frame->titleBaseline);
        self::assertSame(61.0, $frame->legendBaseline);

        $bare = $layout->radial(480.0, 300.0, 1, new ChartLayout(title: false, legend: false));
        self::assertSame(34.0, $bare->plot->y);
        self::assertSame(26.0, $bare->plot->x, 'hidden axes free no side margin here');
    }

    #[Test]
    public function putsThePieLegendUnderOrBesideTheDisc(): void
    {
        $layout = new FrameBuilder();

        $narrow = $layout->pie(480.0, 300.0, 2, false, new ChartLayout());
        self::assertSame(226.0, $narrow->plot->bottom(), 'two legend rows under the disc');
        self::assertSame(248.0, $narrow->categoryBaseline);

        $wide = $layout->pie(720.0, 420.0, 1, true, new ChartLayout());
        self::assertSame(394.0, $wide->plot->bottom());
        $column = $layout->pieLegendColumn(720.0, 420.0, new ChartLayout());
        self::assertEqualsWithDelta($column->x - 26.0, $wide->plot->right(), 1e-9);
        self::assertSame(42.0, $column->y, 'the legend column starts under the title band');
        self::assertSame(408.0, $column->bottom());
        self::assertSame(12.0, $layout->pieLegendColumn(720.0, 420.0, new ChartLayout(title: false))->y);

        $bare = $layout->pie(720.0, 420.0, 1, true, new ChartLayout(legend: false));
        self::assertSame(668.0, $bare->plot->width, 'a hidden legend gives its column back');
    }

    #[Test]
    public function givesTheActivityKeyRowBackWhenTheKeyIsHidden(): void
    {
        $layout = new FrameBuilder();

        self::assertSame(64.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout())->plot->x, 'day labels keep their column');
        self::assertSame(250.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout())->plot->bottom());
        self::assertSame(274.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout(key: false))->plot->bottom());
    }

    #[Test]
    public function keepsASmallerGapAndEdgeAroundAGauge(): void
    {
        $layout = new FrameBuilder();
        $gauge = $layout->gauge(360.0, 220.0, 1, new ChartLayout());
        $radial = $layout->radial(360.0, 220.0, 1, new ChartLayout());

        self::assertSame(73.0, $gauge->plot->y, 'title, one legend row and the gauge gap');
        self::assertSame(207.0, $gauge->plot->bottom());
        self::assertSame($radial->plot->x, $gauge->plot->x);
        self::assertSame($radial->plot->width, $gauge->plot->width);
        self::assertSame(21.0, $layout->gauge(360.0, 220.0, 1, new ChartLayout(title: false, legend: false))->plot->y, 'hidden parts take their bands');
    }
}
