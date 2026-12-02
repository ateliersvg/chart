<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

/**
 * The former name of the frame builder. Each method returns what FrameBuilder returns.
 *
 * @deprecated since 0.8, use FrameBuilder
 */
final readonly class PlotLayout
{
    /** The band the visible title takes above everything else. */
    public const float TITLE_BAND = FrameBuilder::TITLE_BAND;

    private FrameBuilder $builder;

    public function __construct()
    {
        $this->builder = new FrameBuilder();
    }

    /**
     * How far content moves up when the title is hidden.
     */
    public static function titleOffset(ChartLayout $layout): float
    {
        return FrameBuilder::titleOffset($layout);
    }

    /**
     * The width of a cartesian plot, the room its legend wraps in.
     */
    public function cartesianWidth(float $width, ChartLayout $layout = new ChartLayout()): float
    {
        return $this->builder->cartesianWidth($width, $layout);
    }

    /**
     * The plot width of horizontalBar(), the width a legend can wrap in.
     */
    public function horizontalBarWidth(float $width): float
    {
        return $this->builder->horizontalBarWidth($width);
    }

    /**
     * A plot with categories along the bottom and a value scale on the left; with
     * $numericX the bottom carries a value scale too (scatter and bubble charts).
     */
    public function cartesian(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout(), bool $numericX = false): PlotFrame
    {
        return $this->builder->cartesian($width, $height, $legendRows, $layout, $numericX);
    }

    /**
     * A plot with categories on the left and the value scale along the bottom.
     */
    public function horizontalBar(float $width, float $height, bool|int $legendRows = 0, ChartLayout $layout = new ChartLayout()): PlotFrame
    {
        return $this->builder->horizontalBar($width, $height, $legendRows, $layout);
    }
}
