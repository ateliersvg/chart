<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Rect;

final readonly class PlotLayout
{
    /** The band the visible title takes above everything else. */
    public const float TITLE_BAND = 30.0;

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
        return $width - 26.0 - $this->cartesianLeft($layout);
    }

    /**
     * The plot width of horizontalBar(), the width a legend can wrap in.
     */
    public function horizontalBarWidth(float $width): float
    {
        return $width - 30.0 - 108.0;
    }

    /**
     * A plot with categories along the bottom and a value scale on the left; with
     * $numericX the bottom carries a value scale too (scatter and bubble charts).
     */
    public function cartesian(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout(), bool $numericX = false): PlotFrame
    {
        $offset = self::titleOffset($layout);
        $canvas = Rect::fromSize($width, $height);
        $rows = $this->rows($legendRows, $layout);
        $top = 64.0 - $offset + 22.0 * $rows;
        $bottom = $layout->axes || !$numericX ? 54.0 : 30.0;
        $plot = $canvas->inset(new Insets($top, 26.0, $bottom, $this->cartesianLeft($layout)));

        if ($plot->width < 1.0 || $plot->height < 40.0) {
            throw new \Atelier\Chart\Exception\InvalidArgumentException('The chart is too small for its legend and plot. Increase its dimensions or reduce the number of series.');
        }

        return new PlotFrame(
            $canvas,
            $plot,
            34.0,
            61.0 - $offset,
            $plot->bottom() + 28.0,
        );
    }

    /**
     * A plot with categories on the left and the value scale along the bottom.
     */
    public function horizontalBar(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout()): PlotFrame
    {
        $offset = self::titleOffset($layout);
        $canvas = Rect::fromSize($width, $height);
        $rows = $this->rows($legendRows, $layout);
        $top = 64.0 - $offset + 22.0 * $rows;
        $bottom = $layout->axes ? 58.0 : 30.0;
        $plot = $canvas->inset(new Insets($top, 30.0, $bottom, 108.0));

        if ($plot->width < 1.0 || $plot->height < 40.0) {
            throw new \Atelier\Chart\Exception\InvalidArgumentException('The chart is too small for its legend and plot. Increase its dimensions or reduce the number of series.');
        }

        return new PlotFrame(
            $canvas,
            $plot,
            34.0,
            61.0 - $offset,
            $plot->bottom() + 32.0,
        );
    }

    /** The left margin holds the value scale; without axes it matches the right one. */
    private function cartesianLeft(ChartLayout $layout): float
    {
        return $layout->axes ? 62.0 : 26.0;
    }

    private function rows(bool|int $legendRows, ChartLayout $layout): int
    {
        if (!$layout->legend) {
            return 0;
        }

        return \is_bool($legendRows) ? ($legendRows ? 1 : 0) : $legendRows;
    }
}
