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
     * The width of a cartesian plot, the room its legend wraps in.
     */
    public function cartesianWidth(float $width, ChartLayout $layout = new ChartLayout()): float
    {
        return $width - $this->padding($layout)->right - $this->cartesianLeft($layout);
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
     * $numericX the bottom carries a value scale too (scatter and bubble charts).
     */
    public function cartesian(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout(), bool $numericX = false): PlotFrame
    {
        $frame = $this->frame(
            $width,
            $height,
            $layout,
            $this->padding($layout),
            new Insets(0.0, 0.0, $layout->axes || !$numericX ? self::CATEGORY_ROW : self::OVERHANG, $layout->axes ? self::VALUE_COLUMN : 0.0),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
            bottomGap: $layout->axes && $numericX ? self::AXIS_NAME_ROW : 0.0,
        );

        return $this->assertReadable($frame);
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
            $this->padding($layout),
            new Insets(0.0, self::OVERHANG, $layout->axes ? self::VALUE_ROW : 0.0, self::CATEGORY_COLUMN),
            self::VALUE_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
        );

        return $this->assertReadable($frame);
    }

    /**
     * The room of a chart without side scales: radar, strip and activity strip. The
     * family fits its mark inside the plot and centers it there. What overhangs the plot
     * keeps the plot gap from a band under it, as it does from the bands above.
     */
    public function radial(float $width, float $height, int $legendRows, ChartLayout $layout): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            $layout,
            $this->padding($layout),
            Insets::zero(),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
            bottomGap: self::PLOT_GAP,
        );
    }

    /**
     * The room of a gauge: the radial frame, with the smaller gap above and edge below a
     * gauge needs. The gauge fits its stroke and bounds inside the plot and centers there.
     */
    public function gauge(float $width, float $height, int $legendRows, ChartLayout $layout): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            $layout,
            $this->padding($layout, self::GAUGE_EDGE),
            Insets::zero(),
            self::CATEGORY_ROW,
            $this->rows($legendRows, $layout) * self::LEGEND_ROW,
            LegendPosition::Bottom === $layout->legend,
            self::GAUGE_GAP,
        );
    }

    /**
     * The room of a pie disc. Its legend takes a column on the right when $beside, rows
     * above the disc when the layout puts the legend at the top, and rows under it
     * otherwise, the first one on the category baseline.
     */
    public function pie(float $width, float $height, int $legendRows, bool $beside, ChartLayout $layout): PlotFrame
    {
        $rows = null !== $layout->legend ? $legendRows : 0;
        $right = 0.0;
        $bottom = 0.0;
        $above = 0.0;

        if (0 < $rows && $beside) {
            $right = $width * self::PIE_LEGEND_SHARE;
        } elseif (0 < $rows && LegendPosition::Top === $layout->legend) {
            $above = $rows * self::PIE_LEGEND_ROW;
        } elseif (0 < $rows) {
            $bottom = $rows * self::PIE_LEGEND_ROW;
        }

        return $this->frame($width, $height, $layout, $this->padding($layout), new Insets(0.0, $right, $bottom, 0.0), self::LEGEND_ROW, $above);
    }

    /**
     * The room of an activity calendar: day labels on the left, the intensity scale under
     * the grid, or above it when the layout puts the legend at the top.
     */
    public function activityCalendar(float $width, float $height, ChartLayout $layout): PlotFrame
    {
        $above = LegendPosition::Top === $layout->legend;

        return $this->frame(
            $width,
            $height,
            $layout,
            $this->padding($layout),
            new Insets(0.0, 0.0, null !== $layout->legend && !$above ? self::KEY_ROW : 0.0, self::DAY_COLUMN),
            self::KEY_ROW,
            $above ? self::KEY_ROW : 0.0,
        );
    }

    /**
     * The room the legend column of a wide pie chart may take: from the left edge of the
     * column to the right padding, and from under the top title band down to the canvas
     * bottom less the top padding, or to a bottom title band.
     */
    public function pieLegendColumn(float $width, float $height, ChartLayout $layout): Rect
    {
        $padding = $this->padding($layout);
        $x = $width * (1.0 - self::PIE_LEGEND_SHARE);
        $top = $padding->top + (TitlePosition::Top === $layout->title ? self::TITLE_BAND : 0.0);
        $bottom = TitlePosition::Bottom === $layout->title ? $padding->bottom + self::TITLE_BAND : $padding->top;

        return new Rect($x, $top, max(0.0, $width - $padding->right - $x), max(0.0, $height - $bottom - $top));
    }

    /**
     * Cuts the canvas into bands and insets the plot.
     *
     * From the top: the padding, a top title band, a legend band above the plot, and the
     * gap for what overhangs the top of the plot. From the bottom: the padding, a bottom
     * title band, a legend band under the plot, the gap for what overhangs the bottom of
     * the plot (only when a band sits there), and the scale row. The sides keep the
     * padding and the scale columns.
     */
    private function frame(
        float $width,
        float $height,
        ChartLayout $layout,
        Insets $padding,
        Insets $scales,
        float $categoryRow,
        float $legendBand = 0.0,
        bool $legendBelow = false,
        float $gap = self::PLOT_GAP,
        float $bottomGap = 0.0,
    ): PlotFrame {
        $canvas = Rect::fromSize($width, $height);
        $titleAbove = TitlePosition::Top === $layout->title ? self::TITLE_BAND : 0.0;
        $titleBelow = TitlePosition::Bottom === $layout->title ? self::TITLE_BAND : 0.0;
        $legendAbove = $legendBelow ? 0.0 : $legendBand;
        $legendUnder = $legendBelow ? $legendBand : 0.0;
        $bandsUnder = $titleBelow + $legendUnder;
        $left = $padding->left + $scales->left;
        $right = $padding->right + $scales->right;
        $bottom = $padding->bottom + $bandsUnder + (0.0 < $bandsUnder ? $bottomGap : 0.0) + $scales->bottom;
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
     * The edges of the layout, or the ones each family keeps: a top padding above the
     * title band, and an edge on the other sides.
     */
    private function padding(ChartLayout $layout, float $bottom = self::EDGE): Insets
    {
        return $layout->padding ?? new Insets(self::TOP, self::EDGE, $bottom, self::EDGE);
    }

    private function assertReadable(PlotFrame $frame): PlotFrame
    {
        if (1.0 > $frame->plot->width || self::MINIMUM_PLOT_HEIGHT > $frame->plot->height) {
            throw new InvalidArgumentException('The chart is too small for its legend and plot. Increase its dimensions or reduce the number of series.');
        }

        return $frame;
    }

    /** The left margin holds the value scale; without axes it is the padding alone. */
    private function cartesianLeft(ChartLayout $layout): float
    {
        $left = $this->padding($layout)->left;

        return $layout->axes ? $left + self::VALUE_COLUMN : $left;
    }

    private function rows(bool|int $legendRows, ChartLayout $layout): int
    {
        if (null === $layout->legend) {
            return 0;
        }

        return \is_bool($legendRows) ? ($legendRows ? 1 : 0) : $legendRows;
    }
}
