<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Rect;

/**
 * Builds the frame of a chart: cuts the canvas into bands and hands each chart family the
 * rectangle left for its marks.
 *
 * From the top: a padding, the title band, one band per legend row, and a gap that holds what
 * overhangs the top of the plot (a tick label, an axis name, a period label). The sides and the
 * bottom keep an edge padding, plus the rows and columns of the scales the layout draws. A
 * title or legend placed at the bottom takes the same band under the plot. A hidden part takes
 * its band with it. The padding of the layout replaces the edges on all four sides.
 *
 * @internal
 */
final readonly class FrameBuilder
{
    /** The band the visible title takes above everything else. */
    public const float TITLE_BAND = 30.0;

    /**
     * The padding between the canvas edge and the plot, on every side without a scale.
     */
    public const float EDGE = 26.0;

    /**
     * The height of one legend row.
     */
    public const float LEGEND_ROW = 22.0;

    /**
     * The row under a plot that holds its category labels, measured to their baseline.
     */
    public const float CATEGORY_ROW = 28.0;

    /**
     * The row under an activity calendar that holds its intensity key, measured to its baseline.
     */
    public const float KEY_ROW = 24.0;

    /**
     * The height of one row of the pie legend under the disc.
     */
    public const float PIE_LEGEND_ROW = 24.0;

    /**
     * The thickest a strip grows. A taller strip reads as a block rather than a band, so the
     * strip keeps this thickness and centers in the room it has.
     */
    public const float STRIP_THICKNESS = 56.0;

    /** The padding above the title band. */
    private const float TOP = 12.0;

    /** The title baseline, from the top of the title band. */
    private const float TITLE_BASELINE = 22.0;

    /** A legend baseline, from the top of its row. */
    private const float LEGEND_BASELINE = 19.0;

    /** The gap above the plot, for what overhangs its top edge. */
    private const float PLOT_GAP = 22.0;

    /**
     * The gap above a gauge. Nothing overhangs the round top of its arc, so it keeps only the
     * room that sets the arc apart from the title or legend.
     */
    private const float GAUGE_GAP = 9.0;

    /**
     * The edge under a gauge. Its bounds, the lowest thing it draws, stand at the ends of the
     * arc rather than across the width, so they sit nearer the bottom than a row of labels.
     */
    private const float GAUGE_EDGE = 13.0;

    /** The column left of a plot that holds its value scale. */
    private const float VALUE_COLUMN = 36.0;

    /** The column left of a horizontal bar plot that holds its category labels. */
    private const float CATEGORY_COLUMN = 82.0;

    /** The row under a horizontal bar plot that holds its value scale, measured to its baseline. */
    private const float VALUE_ROW = 32.0;

    /**
     * The row under the value scale of a numeric x axis that holds its name, measured from
     * the scale baseline to the name baseline.
     */
    public const float AXIS_NAME_ROW = 18.0;

    /**
     * How far a label of the scales or legends reaches under its baseline. A row measured to
     * its baseline draws this much past it.
     */
    public const float LABEL_DESCENT = 3.0;

    /** How far the intensity scale of an activity calendar reaches under its baseline: the foot of its steps. */
    private const float KEY_DESCENT = 5.0;

    /** How far the rows of a pie legend run past the right of the plot, to the end of their percentages. */
    public const float PIE_ROW_OVERHANG = 9.0;

    /** How far the legend column of a wide pie may reach under the plot. */
    private const float PIE_COLUMN_OVERHANG = 14.0;

    /** How far the period labels of an activity calendar may run past the right of the plot. */
    public const float PERIOD_OVERHANG = 18.0;

    /** The room beyond a plot edge for a mark or label centered on it: a point, the last tick label. */
    private const float OVERHANG = 4.0;

    /** The column left of an activity calendar that holds its day labels. */
    public const float DAY_COLUMN = 38.0;

    /** The share of a wide pie chart the legend column takes on the right. */
    private const float PIE_LEGEND_SHARE = 0.42;

    /** The smallest plot height that still reads as a chart. */
    private const float MINIMUM_PLOT_HEIGHT = 40.0;

    /**
     * How far content moves up when the title band is not at the top.
     */
    public static function titleOffset(ChartLayout $layout): float
    {
        return TitlePosition::Top === $layout->title ? 0.0 : self::TITLE_BAND;
    }

    /**
     * The width of a cartesian plot, the room its legend wraps in. $numericX and $mark are
     * those of cartesian().
     */
    public function cartesianWidth(float $width, ChartLayout $layout = new ChartLayout(), bool $numericX = false, float $mark = 0.0): float
    {
        $padding = $this->sides($layout, $this->cartesianOverhang($layout, $numericX, $mark));

        return $width - $padding->right - $padding->left - ($layout->axes ? self::VALUE_COLUMN : 0.0);
    }

    /**
     * The plot width of horizontalBar(), the width a legend can wrap in.
     */
    public function horizontalBarWidth(float $width, ChartLayout $layout = new ChartLayout()): float
    {
        $padding = $this->padding($layout);

        return $width - $padding->right - self::OVERHANG - $padding->left - self::CATEGORY_COLUMN;
    }

    /**
     * The plot width of radial(), the width a legend can wrap in.
     */
    public function radialWidth(float $width, ChartLayout $layout = new ChartLayout()): float
    {
        return $width - $this->padding($layout)->horizontal();
    }

    /**
     * A plot with categories along the bottom and a value scale on the left; with
     * $numericX the bottom carries a value scale too (scatter and bubble charts), and
     * $mark is how far a point on a bound of the domain reaches past the plot.
     */
    public function cartesian(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout(), bool $numericX = false, float $mark = 0.0): PlotFrame
    {
        $frame = $this->frame(
            $width,
            $height,
            $layout,
            new Insets(0.0, 0.0, $layout->axes || !$numericX ? self::CATEGORY_ROW : self::OVERHANG, $layout->axes ? self::VALUE_COLUMN : 0.0),
            $this->cartesianOverhang($layout, $numericX, $mark),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
        );

        return $this->assertReadable($frame, $layout);
    }

    /**
     * A plot with categories on the left and the value scale along the bottom.
     */
    public function horizontalBar(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout()): PlotFrame
    {
        $frame = $this->frame(
            $width,
            $height,
            $layout,
            new Insets(0.0, self::OVERHANG, $layout->axes ? self::VALUE_ROW : 0.0, self::CATEGORY_COLUMN),
            new Insets(0.0, 0.0, $layout->axes ? self::LABEL_DESCENT : 0.0, 0.0),
            self::VALUE_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
        );

        return $this->assertReadable($frame, $layout);
    }

    /**
     * The room of a chart without side scales: radar, strip and activity strip. The
     * family fits its mark inside the plot and centers it there. $overhang is how far its
     * labels reach under the plot: the bottom radar labels, or the descent of the labels
     * the plot ends on.
     */
    public function radial(float $width, float $height, int $legendRows, ChartLayout $layout, float $overhang = 0.0): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            $layout,
            Insets::zero(),
            new Insets(0.0, 0.0, $overhang, 0.0),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
        );
    }

    /**
     * The room of a gauge: the radial frame, with the smaller gap above and edge below a
     * gauge needs. The gauge fits its stroke and bounds inside the plot and centers there;
     * the descent of the bounds reaches under it.
     */
    public function gauge(float $width, float $height, int $legendRows, ChartLayout $layout): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            $layout,
            Insets::zero(),
            new Insets(0.0, 0.0, $layout->axes ? self::LABEL_DESCENT : 0.0, 0.0),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
            self::GAUGE_GAP,
            self::GAUGE_EDGE,
        );
    }

    /**
     * The room of a pie disc. Its legend takes a column on the right when $beside, rows
     * above the disc when the layout puts the legend at the top, and rows under it
     * otherwise, the first one on the category baseline. Rows run PIE_ROW_OVERHANG past the
     * right of the plot; the column, PIE_COLUMN_OVERHANG under its bottom.
     */
    public function pie(float $width, float $height, int $legendRows, bool $beside, ChartLayout $layout): PlotFrame
    {
        $rows = null !== $layout->legend ? $legendRows : 0;
        $right = 0.0;
        $bottom = 0.0;
        $above = 0.0;
        $overhang = Insets::zero();

        if (0 < $rows && $beside) {
            $right = $width * self::PIE_LEGEND_SHARE;
            $overhang = new Insets(0.0, 0.0, self::PIE_COLUMN_OVERHANG, 0.0);
        } elseif (0 < $rows && LegendPosition::Top === $layout->legend) {
            $above = $rows * self::PIE_LEGEND_ROW;
            $overhang = new Insets(0.0, self::PIE_ROW_OVERHANG, 0.0, 0.0);
        } elseif (0 < $rows) {
            $bottom = $rows * self::PIE_LEGEND_ROW;
            // The last row descends past its share of the bottom margin.
            $overhang = new Insets(0.0, self::PIE_ROW_OVERHANG, self::LEGEND_ROW + self::LABEL_DESCENT - self::PIE_LEGEND_ROW, 0.0);
        }

        return $this->frame($width, $height, $layout, new Insets(0.0, $right, $bottom, 0.0), $overhang, self::LEGEND_ROW, $above);
    }

    /**
     * The room of an activity calendar: day labels on the left, the intensity scale under
     * the grid, or above it when the layout puts the legend at the top. The period labels
     * may run PERIOD_OVERHANG past the right of the plot.
     */
    public function activityCalendar(float $width, float $height, ChartLayout $layout): PlotFrame
    {
        $above = LegendPosition::Top === $layout->legend;
        $under = null !== $layout->legend && !$above;

        return $this->frame(
            $width,
            $height,
            $layout,
            new Insets(0.0, 0.0, $under ? self::KEY_ROW : 0.0, self::DAY_COLUMN),
            new Insets(0.0, self::PERIOD_OVERHANG, $under ? self::KEY_DESCENT : 0.0, 0.0),
            self::KEY_ROW,
            $above ? self::KEY_ROW : 0.0,
        );
    }

    /**
     * The room the legend column of a wide pie chart may take: from the left edge of the
     * column to the right padding, and from under the top title band down to
     * PIE_COLUMN_OVERHANG under the plot, or to a bottom title band.
     */
    public function pieLegendColumn(float $width, PlotFrame $frame, ChartLayout $layout): Rect
    {
        $padding = $this->padding($layout);
        $x = $width * (1.0 - self::PIE_LEGEND_SHARE);
        $top = $padding->top + (TitlePosition::Top === $layout->title ? self::TITLE_BAND : 0.0);
        $bottom = TitlePosition::Bottom === $layout->title
            ? $frame->canvas->bottom() - $padding->bottom - self::TITLE_BAND
            : $frame->plot->bottom() + self::PIE_COLUMN_OVERHANG;

        return new Rect($x, $top, max(0.0, $width - $padding->right - $x), max(0.0, $bottom - $top));
    }

    /**
     * Cuts the canvas into bands and insets the plot.
     *
     * From the top: the padding, a top title band, a legend band above the plot, and the
     * gap for what overhangs the top of the plot. From the bottom: the padding, a bottom
     * title band, a legend band under the plot, and the scale row. The sides keep the
     * padding and the scale columns.
     *
     * $overhang is how far the chart draws past its plot, scale columns, scale row and plot
     * gap: a descent under the scale row, a point past the plot. At the canvas edge it lives
     * in the padding: a padding smaller than it is raised to it, so nothing crosses the edge,
     * and the family edges, which already hold it, are unchanged. A band under the plot keeps
     * it between the band and the scale row; bands above hold it, as they always have.
     * $edge is the family edge under the plot, used without a padding.
     */
    private function frame(
        float $width,
        float $height,
        ChartLayout $layout,
        Insets $scales,
        Insets $overhang,
        float $categoryRow,
        float $legendBand = 0.0,
        bool $legendBelow = false,
        float $gap = self::PLOT_GAP,
        float $edge = self::EDGE,
    ): PlotFrame {
        $canvas = Rect::fromSize($width, $height);
        $titleAbove = TitlePosition::Top === $layout->title ? self::TITLE_BAND : 0.0;
        $titleBelow = TitlePosition::Bottom === $layout->title ? self::TITLE_BAND : 0.0;
        $legendAbove = $legendBelow ? 0.0 : $legendBand;
        $legendUnder = $legendBelow ? $legendBand : 0.0;
        $bandsUnder = $titleBelow + $legendUnder;
        $padding = $this->sides($layout, new Insets(
            0.0 < $titleAbove + $legendAbove ? 0.0 : $overhang->top,
            $overhang->right,
            0.0 < $bandsUnder ? 0.0 : $overhang->bottom,
            $overhang->left,
        ), $edge);
        $left = $padding->left + $scales->left;
        $right = $padding->right + $scales->right;
        $bottom = $padding->bottom + $bandsUnder + (0.0 < $bandsUnder ? $overhang->bottom : 0.0) + $scales->bottom;
        $legendTop = $padding->top + $titleAbove;
        $top = $legendTop + $legendAbove + $gap;
        $plotWidth = max(0.0, $width - $left - $right);
        $plotHeight = max(0.0, $height - $top - $bottom);
        $plot = new Rect(min($left, $width), min($top, $height), $plotWidth, $plotHeight);
        $titleBandUnder = $height - $padding->bottom - $titleBelow;

        return new PlotFrame(
            $canvas,
            $plot,
            (0.0 < $titleBelow ? $titleBandUnder : $padding->top) + self::TITLE_BASELINE,
            ($legendBelow ? $titleBandUnder - $legendUnder : $legendTop) + self::LEGEND_BASELINE,
            $plot->bottom() + $categoryRow,
        );
    }

    /**
     * How far a cartesian chart draws past its plot and scales: the descent of the category
     * row, or the axis name row and its descent under a numeric x scale, and the points on
     * the bounds of a numeric domain where no scale holds them.
     */
    private function cartesianOverhang(ChartLayout $layout, bool $numericX, float $mark): Insets
    {
        if (!$numericX) {
            return new Insets(0.0, 0.0, self::LABEL_DESCENT, 0.0);
        }

        // A full bubble reaches 28 px past a side, and the 26 px edge has held 26 of it since
        // bubbles were drawn: counting the rest would move every bubble chart by 2 px.
        $side = min($mark, self::EDGE);

        return new Insets(
            max(0.0, $mark - self::PLOT_GAP),
            $side,
            $layout->axes ? self::AXIS_NAME_ROW + self::LABEL_DESCENT : max(0.0, $mark - self::OVERHANG),
            $layout->axes ? 0.0 : $side,
        );
    }

    /**
     * The padding on each side, raised to what the chart draws past its plot there.
     */
    private function sides(ChartLayout $layout, Insets $overhang, float $bottom = self::EDGE): Insets
    {
        $padding = $this->padding($layout, $bottom);

        return new Insets(
            max($padding->top, $overhang->top),
            max($padding->right, $overhang->right),
            max($padding->bottom, $overhang->bottom),
            max($padding->left, $overhang->left),
        );
    }

    /**
     * The edges of the layout, or the ones each family keeps: a top padding above the
     * title band, and an edge on the other sides.
     */
    private function padding(ChartLayout $layout, float $bottom = self::EDGE): Insets
    {
        return $layout->padding ?? new Insets(self::TOP, self::EDGE, $bottom, self::EDGE);
    }

    private function assertReadable(PlotFrame $frame, ChartLayout $layout): PlotFrame
    {
        if (1.0 > $frame->plot->width || self::MINIMUM_PLOT_HEIGHT > $frame->plot->height) {
            throw new InvalidArgumentException(\sprintf('The chart is too small for its legend and plot. Increase its dimensions or reduce the number of series%s.', null === $layout->padding ? '' : ', or reduce its padding'));
        }

        return $frame;
    }

    private function rows(bool|int $legendRows, ChartLayout $layout): int
    {
        if (null === $layout->legend) {
            return 0;
        }

        return \is_bool($legendRows) ? ($legendRows ? 1 : 0) : $legendRows;
    }
}
