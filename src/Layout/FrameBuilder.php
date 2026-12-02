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
 * hidden part takes its band with it.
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

    /** The room beyond a plot edge for a mark or label centered on it: a point, the last tick label. */
    private const float OVERHANG = 4.0;

    /** The column left of an activity calendar that holds its day labels. */
    private const float DAY_COLUMN = 38.0;

    /** The share of a wide pie chart the legend column takes on the right. */
    private const float PIE_LEGEND_SHARE = 0.42;

    /** The smallest plot height that still reads as a chart. */
    private const float MINIMUM_PLOT_HEIGHT = 40.0;

    /**
     * How far content moves up when the title is hidden.
     */
    public static function titleOffset(ChartLayout $layout): float
    {
        return $layout->title ? 0.0 : self::TITLE_BAND;
    }

    /**
     * The width of a cartesian plot, the room its legend wraps in.
     */
    public function cartesianWidth(float $width, ChartLayout $layout = new ChartLayout()): float
    {
        return $width - self::EDGE - $this->cartesianLeft($layout);
    }

    /**
     * The plot width of horizontalBar(), the width a legend can wrap in.
     */
    public function horizontalBarWidth(float $width): float
    {
        return $width - self::EDGE - self::OVERHANG - self::EDGE - self::CATEGORY_COLUMN;
    }

    /**
     * The plot width of radial(), the width a legend can wrap in.
     */
    public function radialWidth(float $width): float
    {
        return $width - 2.0 * self::EDGE;
    }

    /**
     * A plot with categories along the bottom and a value scale on the left; with
     * $numericX the bottom carries a value scale too (scatter and bubble charts).
     */
    public function cartesian(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout(), bool $numericX = false): PlotFrame
    {
        $bottom = $layout->axes || !$numericX ? self::EDGE + self::CATEGORY_ROW : self::EDGE + self::OVERHANG;
        $frame = $this->frame(
            $width,
            $height,
            $this->rows($legendRows, $layout),
            $layout,
            new Insets(0.0, self::EDGE, $bottom, $this->cartesianLeft($layout)),
            self::CATEGORY_ROW,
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
            $this->rows($legendRows, $layout),
            $layout,
            new Insets(0.0, self::EDGE + self::OVERHANG, $layout->axes ? self::EDGE + self::VALUE_ROW : self::EDGE, self::EDGE + self::CATEGORY_COLUMN),
            self::VALUE_ROW,
        );

        return $this->assertReadable($frame);
    }

    /**
     * The room of a chart without side scales: radar, strip and activity strip. The
     * family fits its mark inside the plot and centers it there.
     */
    public function radial(float $width, float $height, int $legendRows, ChartLayout $layout): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            $this->rows($legendRows, $layout),
            $layout,
            new Insets(0.0, self::EDGE, self::EDGE, self::EDGE),
            self::CATEGORY_ROW,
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
            $this->rows($legendRows, $layout),
            $layout,
            new Insets(0.0, self::EDGE, self::GAUGE_EDGE, self::EDGE),
            self::CATEGORY_ROW,
            self::GAUGE_GAP,
        );
    }

    /**
     * The room of a pie disc. A narrow chart puts its legend rows under the plot, the first
     * one on the category baseline; a wide one puts its legend in a column on the right.
     */
    public function pie(float $width, float $height, int $legendRows, bool $beside, ChartLayout $layout): PlotFrame
    {
        $rows = $layout->legend ? $legendRows : 0;
        $right = self::EDGE;
        $bottom = self::EDGE;

        if (0 < $rows && $beside) {
            $right = $width * self::PIE_LEGEND_SHARE + self::EDGE;
        } elseif (0 < $rows) {
            $bottom += $rows * self::PIE_LEGEND_ROW;
        }

        return $this->frame($width, $height, 0, $layout, new Insets(0.0, $right, $bottom, self::EDGE), self::LEGEND_ROW);
    }

    /**
     * The room of an activity calendar: day labels on the left, the key under the grid.
     */
    public function activityCalendar(float $width, float $height, ChartLayout $layout): PlotFrame
    {
        return $this->frame(
            $width,
            $height,
            0,
            $layout,
            new Insets(0.0, self::EDGE, self::EDGE + ($layout->key ? self::KEY_ROW : 0.0), self::EDGE + self::DAY_COLUMN),
            self::KEY_ROW,
        );
    }

    /**
     * The room the legend column of a wide pie chart may take: from the left edge of the
     * column to the right edge, and from the end of the title band down to the canvas bottom
     * less the padding kept above the title band.
     */
    public function pieLegendColumn(float $width, float $height, ChartLayout $layout): Rect
    {
        $x = $width * (1.0 - self::PIE_LEGEND_SHARE);
        $top = self::TOP + ($layout->title ? self::TITLE_BAND : 0.0);

        return new Rect($x, $top, max(0.0, $width - self::EDGE - $x), max(0.0, $height - self::TOP - $top));
    }

    /**
     * Stacks the bands from the top, then insets the plot by the given margins.
     */
    private function frame(float $width, float $height, int $legendRows, ChartLayout $layout, Insets $margins, float $categoryRow, float $gap = self::PLOT_GAP): PlotFrame
    {
        $canvas = Rect::fromSize($width, $height);
        $titleBand = $layout->title ? self::TITLE_BAND : 0.0;
        $legendTop = self::TOP + $titleBand;
        $top = $legendTop + $legendRows * self::LEGEND_ROW + $gap;
        $plotWidth = max(0.0, $width - $margins->left - $margins->right);
        $plotHeight = max(0.0, $height - $top - $margins->bottom);
        $plot = new Rect($margins->left, min($top, $height), $plotWidth, $plotHeight);

        return new PlotFrame(
            $canvas,
            $plot,
            self::TOP + self::TITLE_BASELINE,
            $legendTop + self::LEGEND_BASELINE,
            $plot->bottom() + $categoryRow,
        );
    }

    private function assertReadable(PlotFrame $frame): PlotFrame
    {
        if (1.0 > $frame->plot->width || self::MINIMUM_PLOT_HEIGHT > $frame->plot->height) {
            throw new InvalidArgumentException('The chart is too small for its legend and plot. Increase its dimensions or reduce the number of series.');
        }

        return $frame;
    }

    /** The left margin holds the value scale; without axes it matches the right one. */
    private function cartesianLeft(ChartLayout $layout): float
    {
        return $layout->axes ? self::EDGE + self::VALUE_COLUMN : self::EDGE;
    }

    private function rows(bool|int $legendRows, ChartLayout $layout): int
    {
        if (!$layout->legend) {
            return 0;
        }

        return \is_bool($legendRows) ? ($legendRows ? 1 : 0) : $legendRows;
    }
}
