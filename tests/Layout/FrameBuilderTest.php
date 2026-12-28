<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\FrameBuilder;
use Atelier\Chart\Layout\Keys;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Layout\PlotFrame;
use Atelier\Chart\Layout\TitlePosition;
use Atelier\Layout\Geometry\Insets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FrameBuilder::class)]
#[UsesClass(ChartLayout::class)]
#[UsesClass(Keys::class)]
#[UsesClass(PlotFrame::class)]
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
        $column = $layout->pieLegendColumn(720.0, $wide, new ChartLayout());
        self::assertEqualsWithDelta($column->x - 26.0, $wide->plot->right(), 1e-9);
        self::assertSame(42.0, $column->y, 'the legend column starts under the title band');
        self::assertSame(408.0, $column->bottom());
        $untitled = new ChartLayout(title: false);
        self::assertSame(12.0, $layout->pieLegendColumn(720.0, $layout->pie(720.0, 420.0, 1, true, $untitled), $untitled)->y);

        $bare = $layout->pie(720.0, 420.0, 1, true, new ChartLayout(legend: false));
        self::assertSame(668.0, $bare->plot->width, 'a hidden legend gives its column back');
    }

    #[Test]
    public function givesTheActivityKeyRowBackWhenTheLegendIsHidden(): void
    {
        $layout = new FrameBuilder();

        self::assertSame(64.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout())->plot->x, 'day labels keep their column');
        self::assertSame(250.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout())->plot->bottom());
        self::assertSame(274.0, $layout->activityCalendar(480.0, 300.0, new ChartLayout(legend: false))->plot->bottom());
    }

    #[Test]
    public function movesTheActivityKeyRowAboveTheGrid(): void
    {
        $frame = (new FrameBuilder())->activityCalendar(480.0, 300.0, new ChartLayout(legend: LegendPosition::Top));

        self::assertSame(274.0, $frame->plot->bottom(), 'no key row under the grid');
        self::assertSame(88.0, $frame->plot->y, 'title, the key row and the plot gap');
        self::assertSame(61.0, $frame->legendBaseline);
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

    #[Test]
    public function reachesTheCanvasEdgeWithAPaddingOfZero(): void
    {
        $layout = new FrameBuilder();
        $zero = new ChartLayout(padding: Insets::zero());

        $cartesian = $layout->cartesian(720.0, 420.0, 1, $zero);
        self::assertSame(36.0, $cartesian->plot->x, 'the value column stays');
        self::assertSame(720.0, $cartesian->plot->right());
        self::assertSame(74.0, $cartesian->plot->y, 'title band, one legend row and the plot gap');
        self::assertSame(389.0, $cartesian->plot->bottom(), 'the category row stays, and the padding is raised to its descent');
        self::assertSame(417.0, $cartesian->categoryBaseline);
        self::assertSame(22.0, $cartesian->titleBaseline);
        self::assertSame($cartesian->plot->width, $layout->cartesianWidth(720.0, $zero));

        $horizontal = $layout->horizontalBar(720.0, 420.0, 0, $zero);
        self::assertSame(82.0, $horizontal->plot->x);
        self::assertSame(716.0, $horizontal->plot->right(), 'the last tick label keeps its overhang');
        self::assertSame($horizontal->plot->width, $layout->horizontalBarWidth(720.0, $zero));

        $radial = $layout->radial(480.0, 300.0, 0, $zero);
        self::assertSame(0.0, $radial->plot->x);
        self::assertSame(300.0, $radial->plot->bottom());
        self::assertSame(480.0, $layout->radialWidth(480.0, $zero));

        self::assertSame(297.0, $layout->gauge(480.0, 300.0, 0, $zero)->plot->bottom(), 'the gauge edge is raised to the descent of its bounds');
        self::assertSame(300.0, $layout->gauge(480.0, 300.0, 0, new ChartLayout(axes: false, padding: Insets::zero()))->plot->bottom());
        $calendar = $layout->activityCalendar(480.0, 300.0, $zero);
        self::assertSame(38.0, $calendar->plot->x);
        self::assertSame(462.0, $calendar->plot->right(), 'the period labels keep their overhang');
        self::assertSame(295.0, $calendar->plot->bottom() + FrameBuilder::KEY_ROW, 'the key keeps the foot of its steps');
        self::assertSame(471.0, $layout->pie(480.0, 300.0, 1, false, $zero)->plot->right(), 'pie rows keep their overhang');
        $points = $layout->cartesian(480.0, 300.0, 0, new ChartLayout(title: false, axes: false, padding: Insets::zero()), numericX: true, mark: 6.75);
        self::assertSame(6.75, $points->plot->x);
        self::assertSame(473.25, $points->plot->right());
        self::assertSame(293.25, $points->plot->bottom());
        self::assertSame(22.0, $points->plot->y, 'the plot gap holds a point');
        self::assertSame(28.0, $layout->cartesian(480.0, 300.0, 0, new ChartLayout(title: false, legend: false, axes: false, padding: Insets::zero()), numericX: true, mark: 28.0)->plot->y, 'a full bubble reaches past the plot gap');
        self::assertSame(480.0, $layout->pie(480.0, 300.0, 1, false, new ChartLayout(legend: false, padding: Insets::zero()))->plot->width);
    }

    #[Test]
    public function replacesEveryEdgeWithThePadding(): void
    {
        $layout = new FrameBuilder();
        $frame = $layout->cartesian(720.0, 420.0, 0, new ChartLayout(title: false, padding: new Insets(10.0, 20.0, 10.0, 20.0)));

        self::assertSame(56.0, $frame->plot->x, 'the padding and the value column');
        self::assertSame(700.0, $frame->plot->right());
        self::assertSame(32.0, $frame->plot->y, 'the padding and the plot gap');
        self::assertSame(382.0, $frame->plot->bottom(), 'the padding, which holds the descent of the category row, and the row');

        $padded = new ChartLayout(padding: new Insets(10.0, 20.0, 10.0, 20.0));
        $pie = $layout->pie(720.0, 420.0, 1, true, $padded);
        self::assertSame(406.0, $pie->plot->bottom(), 'the bottom padding is raised to what the column reaches under the plot');
        $column = $layout->pieLegendColumn(720.0, $pie, $padded);
        self::assertSame(40.0, $column->y);
        self::assertSame(700.0, $column->right());
        self::assertSame(420.0, $column->bottom());
    }

    #[Test]
    public function keepsAPlotAtTheCanvasEdgeWhenThePaddingTakesAllTheRoom(): void
    {
        $frame = (new FrameBuilder())->radial(100.0, 100.0, 0, new ChartLayout(padding: Insets::all(200.0)));

        self::assertSame(0.0, $frame->plot->width);
        self::assertSame(0.0, $frame->plot->height);
    }

    #[Test]
    public function movesTheTitleBandUnderEverythingElse(): void
    {
        $layout = new FrameBuilder();
        $frame = $layout->cartesian(720.0, 420.0, 0, new ChartLayout(title: TitlePosition::Bottom));

        self::assertSame(34.0, $frame->plot->y, 'the top padding and the plot gap');
        self::assertSame(333.0, $frame->plot->bottom());
        self::assertSame(361.0, $frame->categoryBaseline);
        self::assertSame(386.0, $frame->titleBaseline, 'the title band starts under the descent of the category row');
        self::assertSame(30.0, FrameBuilder::titleOffset(new ChartLayout(title: TitlePosition::Bottom)));

        $bottomTitle = new ChartLayout(title: TitlePosition::Bottom);
        $column = $layout->pieLegendColumn(720.0, $layout->pie(720.0, 420.0, 1, true, $bottomTitle), $bottomTitle);
        self::assertSame(12.0, $column->y);
        self::assertSame(364.0, $column->bottom(), 'the column stops at the title band');
    }

    #[Test]
    public function putsABottomLegendBandAboveABottomTitleBand(): void
    {
        $frame = (new FrameBuilder())->cartesian(720.0, 420.0, 2, new ChartLayout(title: TitlePosition::Bottom, legend: LegendPosition::Bottom));

        self::assertSame(34.0, $frame->plot->y);
        self::assertSame(289.0, $frame->plot->bottom());
        self::assertSame(317.0, $frame->categoryBaseline);
        self::assertSame(339.0, $frame->legendBaseline, 'the first legend row starts under the descent of the category row');
        self::assertSame(386.0, $frame->titleBaseline, 'the title band under both legend rows');
        self::assertGreaterThan($frame->legendBaseline + FrameBuilder::LEGEND_ROW, $frame->titleBaseline);
    }

    #[Test]
    public function putsABottomLegendUnderTheValueScaleOfAHorizontalBar(): void
    {
        $frame = (new FrameBuilder())->horizontalBar(720.0, 420.0, 1, new ChartLayout(legend: LegendPosition::Bottom));

        self::assertSame(64.0, $frame->plot->y);
        self::assertSame(337.0, $frame->plot->bottom());
        self::assertSame(369.0, $frame->categoryBaseline);
        self::assertSame(391.0, $frame->legendBaseline);
    }

    #[Test]
    public function keepsTheRoomOfAnAxisNameAboveABottomLegend(): void
    {
        $frame = (new FrameBuilder())->cartesian(720.0, 420.0, 1, new ChartLayout(legend: LegendPosition::Bottom), numericX: true);

        self::assertSame(351.0, $frame->categoryBaseline);
        self::assertSame(391.0, $frame->legendBaseline, 'the axis name row down to its descent, then the legend row');
        self::assertSame(369.0, $frame->categoryBaseline + FrameBuilder::AXIS_NAME_ROW);
    }

    #[Test]
    public function keepsTheRadarLabelOverhangAboveABottomBand(): void
    {
        $frame = (new FrameBuilder())->radial(480.0, 300.0, 1, new ChartLayout(legend: LegendPosition::Bottom), 16.0);

        self::assertSame(64.0, $frame->plot->y);
        self::assertSame(236.0, $frame->plot->bottom(), 'the label overhang and the legend row under it');
        self::assertSame(271.0, $frame->legendBaseline);
        self::assertSame(274.0, (new FrameBuilder())->radial(480.0, 300.0, 0, new ChartLayout(), 16.0)->plot->bottom(), 'without a band, the edge gives the overhang its room');
    }

    #[Test]
    public function ignoresTheRightLegendOutsideThePie(): void
    {
        $layout = new FrameBuilder();
        $right = new ChartLayout(legend: LegendPosition::Right);

        self::assertEquals($layout->cartesian(720.0, 420.0, 1), $layout->cartesian(720.0, 420.0, 1, $right));
        self::assertEquals($layout->radial(480.0, 300.0, 1, new ChartLayout()), $layout->radial(480.0, 300.0, 1, $right));
        self::assertEquals($layout->activityCalendar(480.0, 300.0, new ChartLayout()), $layout->activityCalendar(480.0, 300.0, $right));
    }

    #[Test]
    public function placesThePieLegendWhereTheLayoutAsks(): void
    {
        $layout = new FrameBuilder();

        $above = $layout->pie(480.0, 300.0, 2, false, new ChartLayout(legend: LegendPosition::Top));
        self::assertSame(112.0, $above->plot->y, 'title, two rows and the plot gap');
        self::assertSame(274.0, $above->plot->bottom());
        self::assertSame(61.0, $above->legendBaseline);

        $under = $layout->pie(720.0, 420.0, 3, false, new ChartLayout(legend: LegendPosition::Bottom));
        self::assertSame(322.0, $under->plot->bottom(), 'three rows under the disc on a wide canvas');

        $beside = $layout->pie(360.0, 300.0, 1, true, new ChartLayout(legend: LegendPosition::Right));
        self::assertEqualsWithDelta(360.0 * 0.58 - 26.0, $beside->plot->right(), 1e-9);
    }
}
