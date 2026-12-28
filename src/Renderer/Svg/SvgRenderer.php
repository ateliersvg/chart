<?php

declare(strict_types=1);

namespace Atelier\Chart\Renderer\Svg;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Formatter\CompactValueFormatter;
use Atelier\Chart\Formatter\ValueFormatterInterface;
use Atelier\Chart\Internal\MinimumSize;
use Atelier\Chart\Internal\Number;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\FrameBuilder;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Layout\PlotFrame;
use Atelier\Chart\Layout\TitlePosition;
use Atelier\Chart\Model\ActivityCell;
use Atelier\Chart\Model\ActivityChart;
use Atelier\Chart\Model\ActivityLayout;
use Atelier\Chart\Model\BarOrientation;
use Atelier\Chart\Model\CartesianChart;
use Atelier\Chart\Model\ChartKind;
use Atelier\Chart\Model\ChartModel;
use Atelier\Chart\Model\DivergingBarChart;
use Atelier\Chart\Model\Gauge;
use Atelier\Chart\Model\PieChart;
use Atelier\Chart\Model\Point;
use Atelier\Chart\Model\PointChart;
use Atelier\Chart\Model\PointChartKind;
use Atelier\Chart\Model\PointSeries;
use Atelier\Chart\Model\Series;
use Atelier\Chart\Model\Slice;
use Atelier\Chart\Model\Sparkline;
use Atelier\Chart\Model\StackedBarChart;
use Atelier\Chart\Model\StripChart;
use Atelier\Chart\Model\StripSegment;
use Atelier\Chart\Renderer\RendererInterface;
use Atelier\Chart\Scale\LinearScale;
use Atelier\Chart\Theme\Theme;
use Atelier\Svg\Document;
use Atelier\Svg\Dumper\CompactXmlDumper;
use Atelier\Svg\Element\Builder;

final readonly class SvgRenderer implements RendererInterface
{
    /** The elements of the numeric scales, left out when the layout hides the axes. */
    private const array AXIS_CLASSES = [
        'atelier-chart__tick-label',
        'atelier-chart__grid-line',
        'atelier-chart__axis-label',
        'atelier-chart__radar-grid',
        'atelier-chart__radar-level',
        'atelier-chart__gauge-bound',
    ];

    /** How far the category labels of a radar sit beyond its outer ring. */
    private const float RADAR_LABEL_GAP = 18.0;

    /** The room beside a radar for the labels of its left and right axes. */
    private const float RADAR_LABEL_WIDTH = 48.0;

    /**
     * The part of the label ring above and below a radar kept inside its plot. The labels
     * overhang the rest into the plot gap and the edge, as tick labels do.
     */
    private const float RADAR_LABEL_INSET = 9.0;

    private const float RADAR_MINIMUM_RADIUS = 32.0;

    /** How far the gauge bounds sit under the ends of the arc, past half of its stroke. */
    private const float GAUGE_BOUND_GAP = 16.0;

    /** The least distance from the gauge center to the baseline of its bounds. */
    private const float GAUGE_BOUND_OFFSET = 27.0;

    /** The font size of the gauge value label. */
    private const float GAUGE_LABEL_SIZE = 28.0;

    /** The thinnest strip that still shows its segments. */
    private const float STRIP_MINIMUM_THICKNESS = 20.0;

    /** The shortest activity strip cell. */
    private const float ACTIVITY_STRIP_MINIMUM_THICKNESS = 24.0;

    /** The smallest pie disc; one with its legend under it stops at the larger one. */
    private const float PIE_MINIMUM_RADIUS = 24.0;
    private const float PIE_MINIMUM_RADIUS_WITH_LEGEND = 30.0;

    /** How far a legend label of the pie reaches above and below its baseline. */
    private const float PIE_LEGEND_ASCENT = 11.0;
    private const float PIE_LEGEND_DESCENT = 3.0;

    /** The estimated width of one character of a category label, as the activity calendar measures it. */
    private const float CATEGORY_CHARACTER_WIDTH = 5.6;

    /** The least room between two category labels side by side. */
    private const float CATEGORY_LABEL_GAP = 8.0;

    /** The estimated width of one character of a value label, as the legends measure theirs. */
    private const float VALUE_CHARACTER_WIDTH = 6.5;

    /** The gap between the end of a horizontal bar and its value label. */
    private const float VALUE_LABEL_GAP = 8.0;

    /** The height a category label takes in the left column of a horizontal bar chart. */
    private const float CATEGORY_LABEL_HEIGHT = 14.0;

    /** The end of a pie legend value from the left of the legend column. */
    private const float PIE_LEGEND_VALUE_X = 176.0;

    /** How far the first strip legend row above a strip sits under its top: its ascent. */
    private const float STRIP_LEGEND_ASCENT = 11.0;

    /** The gap between the cells of an activity calendar. */
    private const float ACTIVITY_CELL_GAP = 4.0;

    public function __construct(
        private ValueFormatterInterface $valueFormatter = new CompactValueFormatter(),
        private PathGeometry $geometry = new PathGeometry(),
        private SvgDocumentFactory $documentFactory = new SvgDocumentFactory(),
        private SvgRenderOptions $options = new SvgRenderOptions(),
        private ChartLayout $layout = new ChartLayout(),
    ) {
    }

    public function render(ChartModel $chart, Theme $theme): string
    {
        return (new CompactXmlDumper())->dump($this->renderToDocument($chart, $theme));
    }

    public function renderToDocument(ChartModel $chart, Theme $theme): Document
    {
        if (null !== $this->layout->size) {
            MinimumSize::check($chart::class, $this->layout->size->width, $this->layout->size->height);
        }
        $builder = $this->documentFactory->create($chart, $theme, $this->options, $this->layout->size);

        if ($chart instanceof CartesianChart) {
            if (ChartKind::Radar === $chart->kind) {
                $this->renderRadar($builder, $chart, $theme);
            } else {
                $this->renderCartesian($builder, $chart, $theme);
            }

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof StackedBarChart) {
            $this->renderStackedBars($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof DivergingBarChart) {
            $this->renderDivergingBars($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof ActivityChart) {
            $this->renderActivity($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof StripChart) {
            $this->renderStrip($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof PieChart) {
            $this->renderPieChart($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof PointChart) {
            $this->renderPointChart($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof Gauge) {
            $this->renderGauge($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        if ($chart instanceof Sparkline) {
            $this->renderSparkline($builder, $chart, $theme);

            return $this->documentFactory->finish($builder);
        }

        throw new InvalidArgumentException(\sprintf('Unsupported chart model %s.', $chart::class));
    }

    private function renderCartesian(Builder $builder, CartesianChart $chart, Theme $theme): void
    {
        $orientation = $this->orientation($chart);
        $legendRows = $this->showsSeriesLegend($chart->series) ? $this->legendRows($chart->series, $this->barPlotWidth($this->width($chart), $orientation)) : 0;
        $frame = $this->barFrame($chart, $orientation, $legendRows);

        $this->renderTitle($builder, $frame->plot->x, $frame->titleBaseline, $chart->title(), $theme);

        if ($this->showsSeriesLegend($chart->series)) {
            $this->renderLegend($builder, $chart->series, $frame, $theme);
        }

        if (BarOrientation::Horizontal === $orientation) {
            $this->renderHorizontalBars($builder, $chart, $frame, $theme);

            return;
        }

        $scale = LinearScale::forValues($chart->values(), $frame->plot->bottom(), $frame->plot->y, domain: $chart->domain);
        $this->renderAxes($builder, $chart, $frame, $scale, $theme);

        match ($chart->kind) {
            ChartKind::Bar => $this->renderBars($builder, $chart, $frame, $scale, $theme),
            ChartKind::Line => $this->renderLines($builder, $chart, $frame, $scale, $theme, false),
            ChartKind::Area => $this->renderLines($builder, $chart, $frame, $scale, $theme, true),
            ChartKind::Radar => throw new InvalidArgumentException('Radar charts use radial layout.'),
        };
    }

    /**
     * @param non-empty-list<Series> $series
     */
    private function renderLegend(Builder $builder, array $series, PlotFrame $frame, Theme $theme): void
    {
        $x = $frame->plot->x;
        $baseline = $frame->legendBaseline;

        foreach ($series as $index => $dataSeries) {
            $itemWidth = $this->legendItemWidth($dataSeries->name);
            if ($x > $frame->plot->x && $x + $itemWidth > $frame->plot->right()) {
                $x = $frame->plot->x;
                $baseline += FrameBuilder::LEGEND_ROW;
            }
            $color = $dataSeries->color ?? $theme->colorAt($index);
            $this->addRect($builder, $x, $baseline - 9.0, 14.0, 4.0, $color, 2.0, 'atelier-chart__legend-mark');
            $this->addText(
                $builder,
                $x + 21.0,
                $baseline,
                $dataSeries->name,
                $theme->mutedTextColor,
                11.0,
                'start',
                500,
                'atelier-chart__legend-label',
            );
            $x += $itemWidth;
        }
    }

    private function renderAxes(
        Builder $builder,
        CartesianChart $chart,
        PlotFrame $frame,
        LinearScale $scale,
        Theme $theme,
    ): void {
        foreach ($scale->ticks() as $tick) {
            $y = $scale->map($tick);
            $isBaseline = abs($tick) < 1e-9;
            $this->addLine(
                $builder,
                $frame->plot->x,
                $y,
                $frame->plot->right(),
                $y,
                $isBaseline ? $theme->axisColor : $theme->gridColor,
                $isBaseline ? 1.25 : 1.0,
                $isBaseline ? 'atelier-chart__baseline' : 'atelier-chart__grid-line',
            );
            $this->addText(
                $builder,
                $frame->plot->x - 11.0,
                $y + 4.0,
                $this->formatValue($tick),
                $theme->mutedTextColor,
                10.5,
                'end',
                400,
                'atelier-chart__tick-label',
            );
        }

        $bandWidth = $frame->plot->width / count($chart->categories);
        $step = $this->categoryStep($chart->categories, $bandWidth);

        foreach ($chart->categories as $index => $category) {
            $this->addCategoryLabel($builder, $frame->plot->x + ($index + 0.5) * $bandWidth, $frame->categoryBaseline, $category, $index, $step, 'middle', $theme);
        }
    }

    private function renderBars(
        Builder $builder,
        CartesianChart $chart,
        PlotFrame $frame,
        LinearScale $scale,
        Theme $theme,
    ): void {
        $bandWidth = $frame->plot->width / count($chart->categories);
        $groupWidth = $bandWidth * 0.72;
        $gap = min(6.0, max(2.0, $bandWidth * 0.025));
        $barWidth = max(1.0, ($groupWidth - $gap * (count($chart->series) - 1)) / count($chart->series));
        $baseline = $scale->map(max($scale->domainMin, min($scale->domainMax, 0.0)));

        foreach ($chart->series as $seriesIndex => $series) {
            $color = $series->color ?? $theme->colorAt($seriesIndex);

            foreach ($series->values as $valueIndex => $value) {
                $valueY = $scale->map($value);
                $x = $frame->plot->x
                    + $valueIndex * $bandWidth
                    + ($bandWidth - $groupWidth) / 2.0
                    + $seriesIndex * ($barWidth + $gap);
                $y = min($valueY, $baseline);
                $height = max(0.75, abs($baseline - $valueY));

                $this->addRect(
                    $builder,
                    $x,
                    $y,
                    $barWidth,
                    $height,
                    $color,
                    min(4.0, $barWidth / 4.0),
                    'atelier-chart__bar',
                    $series,
                    $chart->categories[$valueIndex],
                    $value,
                );

                if ($this->showsValues($chart)) {
                    $this->addText(
                        $builder,
                        $x + $barWidth / 2.0,
                        $value >= 0.0 ? $y - 8.0 : $y + $height + 15.0,
                        $this->formatValue($value),
                        $theme->textColor,
                        10.5,
                        'middle',
                        600,
                        'atelier-chart__value-label',
                    );
                }
            }
        }
    }

    private function renderLines(
        Builder $builder,
        CartesianChart $chart,
        PlotFrame $frame,
        LinearScale $scale,
        Theme $theme,
        bool $area,
    ): void {
        $bandWidth = $frame->plot->width / count($chart->categories);
        $baseline = $scale->map(max($scale->domainMin, min($scale->domainMax, 0.0)));

        foreach ($chart->series as $seriesIndex => $series) {
            $color = $series->color ?? $theme->colorAt($seriesIndex);
            $points = [];

            foreach ($series->values as $valueIndex => $value) {
                $x = $frame->plot->x + ($valueIndex + 0.5) * $bandWidth;
                $y = $scale->map($value);
                $points[] = [$x, $y, $value];
            }

            $path = $this->geometry->cartesianLine($points, $chart->smooth);

            if ($area) {
                $firstX = $points[0][0];
                $lastX = $points[count($points) - 1][0];
                $areaPath = 'M '.$this->format($firstX).' '.$this->format($baseline)
                    .' L '.substr($path, 2)
                    .' L '.$this->format($lastX).' '.$this->format($baseline).' Z';
                $this->addPath($builder, $areaPath, $color, null, 0.0, 0.14, 'atelier-chart__area');
            }

            $this->addPath($builder, $path, 'none', $color, 3.0, null, 'atelier-chart__line');

            foreach ($points as $pointIndex => [$x, $y, $value]) {
                $this->addCircle(
                    $builder,
                    $x,
                    $y,
                    4.0,
                    $theme->backgroundColor,
                    $color,
                    2.5,
                    'atelier-chart__point',
                    $series,
                    $chart->categories[$pointIndex],
                    $value,
                );

                if ($this->showsValues($chart)) {
                    $this->addText(
                        $builder,
                        $x,
                        $y - 11.0,
                        $this->formatValue($value),
                        $theme->textColor,
                        10.5,
                        'middle',
                        600,
                        'atelier-chart__value-label',
                    );
                }
            }
        }
    }

    private function renderRadar(Builder $builder, CartesianChart $chart, Theme $theme): void
    {
        $frameBuilder = new FrameBuilder();
        $legendRows = $this->showsSeriesLegend($chart->series) ? $this->legendRows($chart->series, $frameBuilder->radialWidth($this->width($chart), $this->layout)) : 0;
        // The bottom labels reach past the plot by their gap and baseline shift, less the part
        // of the label ring kept inside, down to their descent.
        $overhang = self::RADAR_LABEL_GAP + 4.0 - self::RADAR_LABEL_INSET + FrameBuilder::LABEL_DESCENT;
        $frame = $frameBuilder->radial($this->width($chart), $this->height($chart), $legendRows, $this->layout, $overhang);
        // The radar and its category labels fit the plot, centered in it.
        $centerX = $frame->plot->x + $frame->plot->width / 2.0;
        $centerY = $frame->plot->y + $frame->plot->height / 2.0;
        $radius = min($frame->plot->width / 2.0 - self::RADAR_LABEL_WIDTH, $frame->plot->height / 2.0 - self::RADAR_LABEL_INSET);
        if (self::RADAR_MINIMUM_RADIUS > $radius) {
            throw $this->tooSmall('The radar chart is too small for its legend and axes. Increase its size or reduce its series.');
        }
        $axisCount = count($chart->categories);
        $scale = LinearScale::forValues($chart->values(), 0.0, $radius, domain: $chart->domain);

        $this->renderTitle($builder, $frame->plot->x, $frame->titleBaseline, $chart->title(), $theme);

        if ($this->showsSeriesLegend($chart->series)) {
            $this->renderLegend($builder, $chart->series, $frame, $theme);
        }

        for ($level = 1; $level <= 5; ++$level) {
            $gridRadius = $radius * $level / 5.0;
            $this->addPath(
                $builder,
                $this->geometry->radarPolygon($centerX, $centerY, $gridRadius, $axisCount),
                'none',
                $theme->gridColor,
                1.15,
                null,
                'atelier-chart__radar-grid',
            );
            $this->addText(
                $builder,
                $centerX + 5.0,
                $centerY - $gridRadius + 10.0,
                $this->formatValue($scale->domainMax * $level / 5.0),
                $theme->mutedTextColor,
                9.0,
                'start',
                500,
                'atelier-chart__radar-level',
            );
        }

        foreach ($chart->categories as $index => $category) {
            $angle = -M_PI / 2.0 + 2.0 * M_PI * $index / $axisCount;
            $axisX = $centerX + $radius * cos($angle);
            $axisY = $centerY + $radius * sin($angle);
            $labelX = $centerX + ($radius + self::RADAR_LABEL_GAP) * cos($angle);
            $labelY = $centerY + ($radius + self::RADAR_LABEL_GAP) * sin($angle) + 4.0;
            $direction = cos($angle);
            $anchor = $direction < -0.2 ? 'end' : ($direction > 0.2 ? 'start' : 'middle');

            $this->addLine(
                $builder,
                $centerX,
                $centerY,
                $axisX,
                $axisY,
                $theme->axisColor,
                1.25,
                'atelier-chart__radar-axis',
            );
            $this->addText(
                $builder,
                $labelX,
                $labelY,
                $category,
                $theme->textColor,
                11.5,
                $anchor,
                600,
                'atelier-chart__radar-label',
            );
        }

        $this->addCircle(
            $builder,
            $centerX,
            $centerY,
            3.0,
            $theme->axisColor,
            $theme->backgroundColor,
            1.5,
            'atelier-chart__radar-center',
        );

        foreach ($chart->series as $seriesIndex => $series) {
            $color = $series->color ?? $theme->colorAt($seriesIndex);
            $path = '';
            $points = [];

            foreach ($series->values as $valueIndex => $value) {
                $angle = -M_PI / 2.0 + 2.0 * M_PI * $valueIndex / $axisCount;
                $pointRadius = $scale->map($value);
                $x = $centerX + $pointRadius * cos($angle);
                $y = $centerY + $pointRadius * sin($angle);
                $points[] = [$x, $y, $value];
                $path .= (0 === $valueIndex ? 'M ' : ' L ').$this->format($x).' '.$this->format($y);
            }

            $path .= ' Z';
            $this->addPath(
                $builder,
                $path,
                'none',
                $color,
                2.75,
                null,
                'atelier-chart__radar-series',
                $series,
                match ($seriesIndex) {
                    0 => null,
                    1 => '8 6',
                    default => '2 5',
                },
            );

            foreach ($points as $pointIndex => [$x, $y, $value]) {
                $this->addCircle(
                    $builder,
                    $x,
                    $y,
                    4.25,
                    $theme->backgroundColor,
                    $color,
                    2.25,
                    'atelier-chart__radar-point',
                    $series,
                    $chart->categories[$pointIndex],
                    $value,
                );

                if ($this->showsValues($chart)) {
                    $this->addText(
                        $builder,
                        $x,
                        $y - 9.0,
                        $this->formatValue($value),
                        $theme->textColor,
                        10.0,
                        'middle',
                        600,
                        'atelier-chart__value-label',
                    );
                }
            }
        }
    }

    private function renderActivity(Builder $builder, ActivityChart $chart, Theme $theme): void
    {
        if (ActivityLayout::Strip === $chart->layout) {
            $this->renderActivityStrip($builder, $chart, $theme);

            return;
        }

        $columnCount = (int) ceil(count($chart->cells) / 7);
        $frame = (new FrameBuilder())->activityCalendar($this->width($chart), $this->height($chart), $this->layout);
        $plot = $frame->plot;
        $gap = self::ACTIVITY_CELL_GAP;
        $cellSize = min(
            ($plot->width - $gap * ($columnCount - 1)) / $columnCount,
            ($plot->height - $gap * 6.0) / 7.0,
        );
        if ($cellSize < 5.0) {
            throw $this->tooSmall('The activity chart is too dense for its dimensions. Increase its size or reduce its cells.');
        }
        // Square cells fill one side of the plot; the grid is centered along the other.
        $gridWidth = $columnCount * $cellSize + ($columnCount - 1) * $gap;
        $gridX = $plot->x + ($plot->width - $gridWidth) / 2.0;
        $gridHeight = 7.0 * $cellSize + 6.0 * $gap;
        $top = $plot->y + ($plot->height - $gridHeight) / 2.0;
        $gridBottom = $top + $gridHeight;
        $maximum = $chart->maximum();

        // The title starts at the left padding, over the day labels.
        $this->renderTitle($builder, $plot->x - FrameBuilder::DAY_COLUMN, $frame->titleBaseline, $chart->title(), $theme);

        foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $row => $day) {
            $this->addText(
                $builder,
                $gridX - 10.0,
                $top + $row * ($cellSize + $gap) + $cellSize / 2.0 + 4.0,
                $day,
                $theme->mutedTextColor,
                9.5,
                'end',
                500,
                'atelier-chart__activity-day',
            );
        }

        // A period label spans as many columns as its text needs, so neighbours never overlap.
        $labelWidth = self::CATEGORY_CHARACTER_WIDTH * max(array_map(static fn (ActivityCell $cell): int => mb_strlen($cell->category), $chart->cells)) + 10.0;
        $labelStep = max(1, (int) ceil($columnCount / 6), (int) ceil($labelWidth / ($cellSize + $gap)));

        foreach ($chart->cells as $index => $cell) {
            $column = intdiv($index, 7);
            $row = $index % 7;
            $ratio = $maximum > 0.0 ? $cell->value / $maximum : 0.0;
            $fill = $cell->color ?? ($cell->value > 0.0 ? $theme->colorAt(0) : $theme->gridColor);
            $opacity = null !== $cell->color || 0.0 === $cell->value ? 1.0 : 0.22 + 0.78 * $ratio;

            $this->addActivityCell(
                $builder,
                $gridX + $column * ($cellSize + $gap),
                $top + $row * ($cellSize + $gap),
                $cellSize,
                $cellSize,
                $fill,
                $opacity,
                max(min(3.0, $cellSize / 4.0), $cellSize * 0.15),
                'atelier-chart__activity-cell',
                $chart,
                $cell,
            );

            $labelX = $gridX + $column * ($cellSize + $gap);
            $label = 0 === $row ? $this->layout->keys->label($cell->category, $column, $labelStep) : null;
            if (null !== $label && $labelX + self::CATEGORY_CHARACTER_WIDTH * mb_strlen($label) <= $plot->right() + FrameBuilder::PERIOD_OVERHANG) {
                $this->addText($builder, $labelX, $top - 11.0, $label, $theme->mutedTextColor, 9.0, 'start', 500, 'atelier-chart__activity-period');
            }
        }

        if (null === $this->layout->legend) {
            return;
        }

        // The intensity scale sits against the right edge of the grid, under it, or above it
        // with its labels on the legend baseline. Either way it follows the grid as the grid
        // centers in the plot.
        $legendY = LegendPosition::Top === $this->layout->legend
            ? $frame->legendBaseline - 3.0 + ($top - $plot->y)
            : $frame->categoryBaseline + ($gridBottom - $plot->bottom());
        $legendX = $gridX + $gridWidth - 94.0;
        $this->addText($builder, $legendX - 8.0, $legendY + 3.0, 'Less', $theme->mutedTextColor, 9.0, 'end', 500, 'atelier-chart__activity-legend-label');

        for ($level = 0; $level < 4; ++$level) {
            $fill = 0 === $level ? $theme->gridColor : $theme->colorAt(0);

            $builder->rect($this->round($legendX + $level * 17.0), $this->round($legendY - 8.0), 13.0, 13.0, 2.5);
            $builder->attr('fill', $fill);
            $builder->attr('fill-opacity', $this->format(0 === $level ? 1.0 : 0.22 + 0.26 * $level));
            $this->addClass($builder, 'atelier-chart__activity-legend-step');
            $builder->end();
        }

        $this->addText($builder, $legendX + 72.0, $legendY + 3.0, 'More', $theme->mutedTextColor, 9.0, 'start', 500, 'atelier-chart__activity-legend-label');
    }

    private function renderActivityStrip(Builder $builder, ActivityChart $chart, Theme $theme): void
    {
        $lastCell = $chart->cells[array_key_last($chart->cells)];
        // The current label shares the title row: the row stays while either shows.
        $titleRow = null !== $this->layout->title || null !== $lastCell->label;
        $frame = (new FrameBuilder())->radial($this->width($chart), $this->height($chart), 0, new ChartLayout(
            title: $titleRow ? ($this->layout->title ?? TitlePosition::Top) : false,
            padding: $this->layout->padding,
        ), FrameBuilder::LABEL_DESCENT);
        $left = $frame->plot->x;
        $columnWidth = $frame->plot->width / count($chart->cells);
        if ($columnWidth < 2.0) {
            throw $this->tooSmall('The activity strip is too dense for its width. Increase its width or reduce its cells.');
        }
        // The cells and their bound labels under them are centered in the plot.
        $cellHeight = max(self::ACTIVITY_STRIP_MINIMUM_THICKNESS, min(FrameBuilder::STRIP_THICKNESS, $frame->plot->height - FrameBuilder::CATEGORY_ROW));
        $top = $frame->plot->y + max(0.0, ($frame->plot->height - FrameBuilder::CATEGORY_ROW - $cellHeight) / 2.0);
        $cellGap = min(2.0, $columnWidth * 0.22);
        $maximum = $chart->maximum();

        $this->renderTitle($builder, $left, $frame->titleBaseline, $chart->title(), $theme);

        if (null !== $lastCell->label) {
            $this->addText($builder, $frame->plot->right(), $frame->titleBaseline, $lastCell->label, $lastCell->color ?? $theme->textColor, 13.0, 'end', 600, 'atelier-chart__activity-current');
        }

        foreach ($chart->cells as $index => $cell) {
            $ratio = $maximum > 0.0 ? $cell->value / $maximum : 0.0;
            $fill = $cell->color ?? ($cell->value > 0.0 ? $theme->colorAt(0) : $theme->gridColor);
            $opacity = null !== $cell->color || 0.0 === $cell->value ? 1.0 : 0.22 + 0.78 * $ratio;

            $this->addActivityCell(
                $builder,
                $left + $index * $columnWidth + $cellGap / 2.0,
                $top,
                max(1.0, $columnWidth - $cellGap),
                $cellHeight,
                $fill,
                $opacity,
                min(2.0, $columnWidth / 3.0),
                'atelier-chart__activity-cell atelier-chart__activity-cell--strip',
                $chart,
                $cell,
            );
        }

        $labelY = $top + $cellHeight + FrameBuilder::CATEGORY_ROW;
        $firstCell = $chart->cells[0];

        $this->addText($builder, $left, $labelY, $firstCell->category, $theme->mutedTextColor, 10.0, 'start', 550, 'atelier-chart__activity-bound');
        $this->addText($builder, $frame->plot->right(), $labelY, $lastCell->category, $theme->mutedTextColor, 10.0, 'end', 550, 'atelier-chart__activity-bound');

        if (null !== $chart->summary) {
            $this->addText($builder, $left + $frame->plot->width / 2.0, $labelY, $chart->summary, $theme->textColor, 11.0, 'middle', 650, 'atelier-chart__activity-summary');
        }
    }

    private function renderStrip(Builder $builder, StripChart $chart, Theme $theme): void
    {
        $frame = (new FrameBuilder())->radial($this->width($chart), $this->height($chart), 0, $this->layout, FrameBuilder::LABEL_DESCENT);
        $left = $frame->plot->x;
        $plotWidth = $frame->plot->width;
        $showsLegend = $chart->showsLegend && null !== $this->layout->legend;
        $legendAbove = LegendPosition::Top === $this->layout->legend;
        $total = $chart->totalWeight();
        $paletteIndices = [];
        $colors = [];
        $legend = [];

        foreach ($chart->segments as $segment) {
            $paletteIndices[$segment->label] ??= count($paletteIndices);
            $color = $segment->color ?? $theme->colorAt($paletteIndices[$segment->label]);
            $colors[] = $color;
            $legendKey = json_encode([$segment->label, $color], JSON_THROW_ON_ERROR);
            $legend[$legendKey] = [$segment->label, $color];
        }

        $columns = max(1, (int) floor($plotWidth / 150.0));
        $columnWidth = $plotWidth / $columns;
        $rows = $showsLegend ? (int) ceil(count($legend) / $columns) : 0;
        // The legend rows hang under the strip, or above it; strip and legend are centered in
        // the plot together.
        $legendHeight = 0 < $rows ? FrameBuilder::CATEGORY_ROW + ($rows - 1) * FrameBuilder::LEGEND_ROW : 0.0;
        $stripHeight = min(FrameBuilder::STRIP_THICKNESS, $frame->plot->height - $legendHeight);
        if (self::STRIP_MINIMUM_THICKNESS > $stripHeight) {
            throw $this->tooSmall('The strip legend is too tall for the chart. Increase its size or hide the legend.');
        }
        $blockTop = $frame->plot->y + ($frame->plot->height - $legendHeight - $stripHeight) / 2.0;
        $top = $legendAbove ? $blockTop + $legendHeight : $blockTop;
        $firstLegendBaseline = $legendAbove ? $blockTop + self::STRIP_LEGEND_ASCENT : $top + $stripHeight + FrameBuilder::CATEGORY_ROW;

        $this->renderTitle($builder, $left, $frame->titleBaseline, $chart->title(), $theme);
        $offset = 0.0;
        $lastIndex = array_key_last($chart->segments);

        foreach ($chart->segments as $index => $segment) {
            $start = $left + $plotWidth * ($offset / $total);
            $offset += $segment->weight;
            $end = $index === $lastIndex ? $left + $plotWidth : $left + $plotWidth * ($offset / $total);
            $this->addStripSegment($builder, $start, $top, $end - $start, $stripHeight, $colors[$index], $segment, $segment->weight / $total);
        }

        if (!$showsLegend) {
            return;
        }

        foreach (array_values($legend) as $index => [$label, $color]) {
            if (19.0 + 6.5 * mb_strlen($label) > $columnWidth) {
                throw $this->tooSmall('The strip legend label is too wide for the chart. Increase its width or hide the legend.');
            }
            $x = $left + ($index % $columns) * $columnWidth;
            $y = $firstLegendBaseline + intdiv($index, $columns) * FrameBuilder::LEGEND_ROW;
            $this->addRect($builder, $x, $y - 7.0, 12.0, 4.0, $color, 2.0, 'atelier-chart__strip-legend-mark');
            $this->addText($builder, $x + 19.0, $y, $label, $theme->textColor, 11.0, 'start', 600, 'atelier-chart__strip-legend-label');
        }
    }

    private function renderStackedBars(Builder $builder, StackedBarChart $chart, Theme $theme): void
    {
        $orientation = $this->orientation($chart);
        $legendRows = $this->showsSeriesLegend($chart->series) ? $this->legendRows($chart->series, $this->barPlotWidth($this->width($chart), $orientation)) : 0;
        $frame = $this->barFrame($chart, $orientation, $legendRows);

        $this->renderTitle($builder, $frame->plot->x, $frame->titleBaseline, $chart->title(), $theme);

        if ($this->showsSeriesLegend($chart->series)) {
            $this->renderLegend($builder, $chart->series, $frame, $theme);
        }

        if (BarOrientation::Horizontal === $orientation) {
            $this->renderHorizontalStackedBars($builder, $chart, $frame, $theme);

            return;
        }

        $this->renderVerticalStackedBars($builder, $chart, $frame, $theme);
    }

    private function renderVerticalStackedBars(
        Builder $builder,
        StackedBarChart $chart,
        PlotFrame $frame,
        Theme $theme,
    ): void {
        $scale = LinearScale::forValues($chart->totals(), $frame->plot->bottom(), $frame->plot->y);
        $bandWidth = $frame->plot->width / count($chart->categories);
        $barWidth = $bandWidth * 0.68;
        $step = $this->categoryStep($chart->categories, $bandWidth);

        foreach ($scale->ticks() as $tick) {
            $y = $scale->map($tick);
            $this->addLine(
                $builder,
                $frame->plot->x,
                $y,
                $frame->plot->right(),
                $y,
                abs($tick) < 1e-9 ? $theme->axisColor : $theme->gridColor,
                abs($tick) < 1e-9 ? 1.25 : 1.0,
                abs($tick) < 1e-9 ? 'atelier-chart__baseline' : 'atelier-chart__grid-line',
            );
            $this->addText(
                $builder,
                $frame->plot->x - 11.0,
                $y + 4.0,
                $this->formatValue($tick),
                $theme->mutedTextColor,
                10.5,
                'end',
                400,
                'atelier-chart__tick-label',
            );
        }

        foreach ($chart->categories as $categoryIndex => $category) {
            $x = $frame->plot->x + $categoryIndex * $bandWidth + ($bandWidth - $barWidth) / 2.0;
            $offset = 0.0;

            foreach ($chart->series as $seriesIndex => $series) {
                $value = $series->values[$categoryIndex];
                $startY = $scale->map($offset);
                $offset += $value;
                $endY = $scale->map($offset);
                $height = max(0.75, $startY - $endY);

                $this->addRect(
                    $builder,
                    $x,
                    $endY,
                    $barWidth,
                    $height,
                    $series->color ?? $theme->colorAt($seriesIndex),
                    0.0,
                    'atelier-chart__stacked-segment',
                    $series,
                    $category,
                    $value,
                );

                if ($this->showsValues($chart) && $height >= 20.0) {
                    $this->addText(
                        $builder,
                        $x + $barWidth / 2.0,
                        $endY + $height / 2.0 + 4.0,
                        $this->formatValue($value),
                        $theme->backgroundColor,
                        10.0,
                        'middle',
                        600,
                        'atelier-chart__stacked-value',
                    );
                }
            }

            $this->addCategoryLabel($builder, $x + $barWidth / 2.0, $frame->categoryBaseline, $category, $categoryIndex, $step, 'middle', $theme);
        }
    }

    private function renderHorizontalStackedBars(
        Builder $builder,
        StackedBarChart $chart,
        PlotFrame $frame,
        Theme $theme,
    ): void {
        $scale = LinearScale::forValues($chart->totals(), $frame->plot->x, $frame->plot->right());
        $bandHeight = $frame->plot->height / count($chart->categories);
        $barHeight = $bandHeight * 0.62;
        $step = $this->categoryRowStep($bandHeight);

        $this->renderHorizontalValueScale($builder, $scale, $frame, $theme);

        foreach ($chart->categories as $categoryIndex => $category) {
            $y = $frame->plot->y + $categoryIndex * $bandHeight + ($bandHeight - $barHeight) / 2.0;
            $offset = 0.0;

            $this->addCategoryLabel($builder, $frame->plot->x - 12.0, $y + $barHeight / 2.0 + 4.0, $category, $categoryIndex, $step, 'end', $theme);

            foreach ($chart->series as $seriesIndex => $series) {
                $value = $series->values[$categoryIndex];
                $startX = $scale->map($offset);
                $offset += $value;
                $endX = $scale->map($offset);
                $width = max(0.75, $endX - $startX);

                $this->addRect(
                    $builder,
                    $startX,
                    $y,
                    $width,
                    $barHeight,
                    $series->color ?? $theme->colorAt($seriesIndex),
                    0.0,
                    'atelier-chart__stacked-segment',
                    $series,
                    $category,
                    $value,
                );

                if ($this->showsValues($chart) && $width >= 30.0) {
                    $this->addText(
                        $builder,
                        $startX + $width / 2.0,
                        $y + $barHeight / 2.0 + 4.0,
                        $this->formatValue($value),
                        $theme->backgroundColor,
                        10.0,
                        'middle',
                        600,
                        'atelier-chart__stacked-value',
                    );
                }
            }
        }
    }

    /**
     * Grouped bars turned a quarter: categories down the left, one row of bars per category,
     * the value scale along the bottom, and each value label at the end of its bar.
     */
    private function renderHorizontalBars(
        Builder $builder,
        CartesianChart $chart,
        PlotFrame $frame,
        Theme $theme,
    ): void {
        $scale = LinearScale::forValues($chart->values(), $frame->plot->x, $frame->plot->right(), domain: $chart->domain);
        $bandHeight = $frame->plot->height / count($chart->categories);
        $groupHeight = $bandHeight * 0.72;
        $gap = min(6.0, max(2.0, $bandHeight * 0.025));
        $barHeight = max(1.0, ($groupHeight - $gap * (count($chart->series) - 1)) / count($chart->series));
        $baseline = $scale->map(max($scale->domainMin, min($scale->domainMax, 0.0)));
        $step = $this->categoryRowStep($bandHeight);

        $this->renderHorizontalValueScale($builder, $scale, $frame, $theme);

        foreach ($chart->categories as $index => $category) {
            $this->addCategoryLabel($builder, $frame->plot->x - 12.0, $frame->plot->y + ($index + 0.5) * $bandHeight + 4.0, $category, $index, $step, 'end', $theme);
        }

        foreach ($chart->series as $seriesIndex => $series) {
            $color = $series->color ?? $theme->colorAt($seriesIndex);

            foreach ($series->values as $valueIndex => $value) {
                $valueX = $scale->map($value);
                $x = min($valueX, $baseline);
                $y = $frame->plot->y
                    + $valueIndex * $bandHeight
                    + ($bandHeight - $groupHeight) / 2.0
                    + $seriesIndex * ($barHeight + $gap);
                $width = max(0.75, abs($valueX - $baseline));

                $this->addRect(
                    $builder,
                    $x,
                    $y,
                    $width,
                    $barHeight,
                    $color,
                    min(4.0, $barHeight / 4.0),
                    'atelier-chart__bar',
                    $series,
                    $chart->categories[$valueIndex],
                    $value,
                );

                if ($this->showsValues($chart)) {
                    $this->addBarEndLabel($builder, $frame, $x, $width, $y + $barHeight / 2.0 + 4.0, $value, $theme);
                }
            }
        }
    }

    /**
     * The value label at the end of a horizontal bar, past it. When the plot ends before the
     * label does and the bar can hold it, the label goes inside the end of the bar instead,
     * so it never runs into the category column or past the plot.
     */
    private function addBarEndLabel(Builder $builder, PlotFrame $frame, float $x, float $width, float $baseline, float $value, Theme $theme): void
    {
        $label = $this->formatValue($value);
        $labelWidth = self::VALUE_CHARACTER_WIDTH * mb_strlen($label) + self::VALUE_LABEL_GAP;
        $positive = $value >= 0.0;
        $end = $positive ? $x + $width : $x;
        $room = $positive ? $frame->plot->right() - $end : $end - $frame->plot->x;
        $inside = $labelWidth > $room && $width >= $labelWidth + self::VALUE_LABEL_GAP;
        $forward = $positive !== $inside;

        $this->addText(
            $builder,
            $forward ? $end + self::VALUE_LABEL_GAP : $end - self::VALUE_LABEL_GAP,
            $baseline,
            $label,
            $inside ? $theme->backgroundColor : $theme->textColor,
            10.5,
            $forward ? 'start' : 'end',
            600,
            'atelier-chart__value-label',
        );
    }

    /** The grid lines and tick labels of a value scale along the bottom of a horizontal bar chart. */
    private function renderHorizontalValueScale(Builder $builder, LinearScale $scale, PlotFrame $frame, Theme $theme): void
    {
        foreach ($scale->ticks() as $tick) {
            $x = $scale->map($tick);
            $this->addLine(
                $builder,
                $x,
                $frame->plot->y,
                $x,
                $frame->plot->bottom(),
                abs($tick) < 1e-9 ? $theme->axisColor : $theme->gridColor,
                abs($tick) < 1e-9 ? 1.25 : 1.0,
                abs($tick) < 1e-9 ? 'atelier-chart__baseline' : 'atelier-chart__grid-line',
            );
            $this->addText(
                $builder,
                $x,
                $frame->categoryBaseline,
                $this->formatValue($tick),
                $theme->mutedTextColor,
                10.5,
                'middle',
                400,
                'atelier-chart__tick-label',
            );
        }
    }

    private function barPlotWidth(float $width, BarOrientation $orientation): float
    {
        return BarOrientation::Horizontal === $orientation
            ? (new FrameBuilder())->horizontalBarWidth($width, $this->layout)
            : (new FrameBuilder())->cartesianWidth($width, $this->layout);
    }

    /** The frame of a bar, line, area, stacked or diverging chart in its orientation. */
    private function barFrame(CartesianChart|StackedBarChart|DivergingBarChart $chart, BarOrientation $orientation, int $legendRows): PlotFrame
    {
        return BarOrientation::Horizontal === $orientation
            ? (new FrameBuilder())->horizontalBar($this->width($chart), $this->height($chart), $legendRows, $this->layout)
            : (new FrameBuilder())->cartesian($this->width($chart), $this->height($chart), $legendRows, $this->layout);
    }

    private function renderDivergingBars(Builder $builder, DivergingBarChart $chart, Theme $theme): void
    {
        $orientation = $this->orientation($chart);
        $legendRows = null !== $this->layout->legend ? $this->legendRows($chart->series, $this->barPlotWidth($this->width($chart), $orientation)) : 0;
        $frame = $this->barFrame($chart, $orientation, $legendRows);

        $this->renderTitle($builder, $frame->plot->x, $frame->titleBaseline, $chart->title(), $theme);
        if (null !== $this->layout->legend) {
            $this->renderLegend($builder, $chart->series, $frame, $theme);
        }

        if (BarOrientation::Horizontal === $orientation) {
            $this->renderHorizontalDivergingBars($builder, $chart, $frame, $theme);

            return;
        }

        $this->renderVerticalDivergingBars($builder, $chart, $frame, $theme);
    }

    private function renderVerticalDivergingBars(
        Builder $builder,
        DivergingBarChart $chart,
        PlotFrame $frame,
        Theme $theme,
    ): void {
        $centerY = $frame->plot->y + $frame->plot->height / 2.0;
        $scale = LinearScale::forValues([0.0, $chart->maximumMagnitude()], 0.0, $frame->plot->height / 2.0, 4);

        foreach ($scale->ticks() as $tick) {
            $distance = $scale->map($tick);
            if (abs($tick) < 1e-9) {
                $this->addLine(
                    $builder,
                    $frame->plot->x,
                    $centerY,
                    $frame->plot->right(),
                    $centerY,
                    $theme->axisColor,
                    1.5,
                    'atelier-chart__baseline',
                );
                $this->addText(
                    $builder,
                    $frame->plot->x - 11.0,
                    $centerY + 4.0,
                    '0',
                    $theme->mutedTextColor,
                    10.5,
                    'end',
                    400,
                    'atelier-chart__tick-label',
                );

                continue;
            }

            foreach ([[$centerY - $distance, $tick], [$centerY + $distance, -$tick]] as [$y, $labelValue]) {
                $this->addLine(
                    $builder,
                    $frame->plot->x,
                    $y,
                    $frame->plot->right(),
                    $y,
                    $theme->gridColor,
                    1.0,
                    'atelier-chart__grid-line',
                );
                $this->addText(
                    $builder,
                    $frame->plot->x - 11.0,
                    $y + 4.0,
                    $this->formatValue($labelValue),
                    $theme->mutedTextColor,
                    10.5,
                    'end',
                    400,
                    'atelier-chart__tick-label',
                );
            }
        }

        $bandWidth = $frame->plot->width / count($chart->categories);
        $barWidth = min(28.0, $bandWidth * 0.34);
        $step = $this->categoryStep($chart->categories, $bandWidth);

        foreach ($chart->categories as $categoryIndex => $category) {
            $x = $frame->plot->x + ($categoryIndex + 0.5) * $bandWidth - $barWidth / 2.0;
            $positive = $chart->series[0]->values[$categoryIndex];
            $negative = $chart->series[1]->values[$categoryIndex];
            $positiveHeight = $scale->map($positive);
            $negativeHeight = $scale->map($negative);

            $this->addRect(
                $builder,
                $x,
                $centerY - $positiveHeight,
                $barWidth,
                $positiveHeight,
                $chart->series[0]->color ?? $theme->colorAt(0),
                min(6.0, $barWidth / 2.0),
                'atelier-chart__diverging-bar',
                $chart->series[0],
                $category,
                $positive,
            );
            $this->addRect(
                $builder,
                $x,
                $centerY,
                $barWidth,
                $negativeHeight,
                $chart->series[1]->color ?? $theme->colorAt(1),
                min(6.0, $barWidth / 2.0),
                'atelier-chart__diverging-bar',
                $chart->series[1],
                $category,
                -$negative,
            );

            if ($this->showsValues($chart)) {
                $this->addText(
                    $builder,
                    $x + $barWidth / 2.0,
                    $centerY - $positiveHeight - 8.0,
                    $this->formatValue($positive),
                    $theme->textColor,
                    10.0,
                    'middle',
                    600,
                    'atelier-chart__value-label',
                );
                $this->addText(
                    $builder,
                    $x + $barWidth / 2.0,
                    $centerY + $negativeHeight + 15.0,
                    $this->formatValue(-$negative),
                    $theme->textColor,
                    10.0,
                    'middle',
                    600,
                    'atelier-chart__value-label',
                );
            }

            $this->addCategoryLabel($builder, $x + $barWidth / 2.0, $frame->categoryBaseline, $category, $categoryIndex, $step, 'middle', $theme);
        }
    }

    private function renderHorizontalDivergingBars(
        Builder $builder,
        DivergingBarChart $chart,
        PlotFrame $frame,
        Theme $theme,
    ): void {
        $centerX = $frame->plot->x + $frame->plot->width / 2.0;
        $scale = LinearScale::forValues([0.0, $chart->maximumMagnitude()], 0.0, $frame->plot->width / 2.0, 4);

        foreach ($scale->ticks() as $tick) {
            $distance = $scale->map($tick);
            if (abs($tick) < 1e-9) {
                $this->addLine(
                    $builder,
                    $centerX,
                    $frame->plot->y,
                    $centerX,
                    $frame->plot->bottom(),
                    $theme->axisColor,
                    1.5,
                    'atelier-chart__baseline',
                );
                $this->addText(
                    $builder,
                    $centerX,
                    $frame->categoryBaseline,
                    '0',
                    $theme->mutedTextColor,
                    10.5,
                    'middle',
                    400,
                    'atelier-chart__tick-label',
                );

                continue;
            }

            foreach ([[$centerX - $distance, -$tick], [$centerX + $distance, $tick]] as [$x, $labelValue]) {
                $this->addLine(
                    $builder,
                    $x,
                    $frame->plot->y,
                    $x,
                    $frame->plot->bottom(),
                    $theme->gridColor,
                    1.0,
                    'atelier-chart__grid-line',
                );
                $this->addText(
                    $builder,
                    $x,
                    $frame->categoryBaseline,
                    $this->formatValue($labelValue),
                    $theme->mutedTextColor,
                    10.5,
                    'middle',
                    400,
                    'atelier-chart__tick-label',
                );
            }
        }

        $bandHeight = $frame->plot->height / count($chart->categories);
        $barHeight = min(30.0, $bandHeight * 0.48);
        $step = $this->categoryRowStep($bandHeight);

        foreach ($chart->categories as $categoryIndex => $category) {
            $y = $frame->plot->y + ($categoryIndex + 0.5) * $bandHeight - $barHeight / 2.0;
            $positive = $chart->series[0]->values[$categoryIndex];
            $negative = $chart->series[1]->values[$categoryIndex];
            $positiveWidth = $scale->map($positive);
            $negativeWidth = $scale->map($negative);

            $this->addRect(
                $builder,
                $centerX,
                $y,
                $positiveWidth,
                $barHeight,
                $chart->series[0]->color ?? $theme->colorAt(0),
                min(6.0, $barHeight / 2.0),
                'atelier-chart__diverging-bar',
                $chart->series[0],
                $category,
                $positive,
            );
            $this->addRect(
                $builder,
                $centerX - $negativeWidth,
                $y,
                $negativeWidth,
                $barHeight,
                $chart->series[1]->color ?? $theme->colorAt(1),
                min(6.0, $barHeight / 2.0),
                'atelier-chart__diverging-bar',
                $chart->series[1],
                $category,
                -$negative,
            );

            if ($this->showsValues($chart)) {
                $this->addText(
                    $builder,
                    $centerX + $positiveWidth + 8.0,
                    $y + $barHeight / 2.0 + 4.0,
                    $this->formatValue($positive),
                    $theme->textColor,
                    10.0,
                    'start',
                    600,
                    'atelier-chart__value-label',
                );
                $this->addText(
                    $builder,
                    $centerX - $negativeWidth - 8.0,
                    $y + $barHeight / 2.0 + 4.0,
                    $this->formatValue(-$negative),
                    $theme->textColor,
                    10.0,
                    'end',
                    600,
                    'atelier-chart__value-label',
                );
            }

            $this->addCategoryLabel($builder, $frame->plot->x - 12.0, $y + $barHeight / 2.0 + 4.0, $category, $categoryIndex, $step, 'end', $theme);
        }
    }

    private function renderPieChart(Builder $builder, PieChart $chart, Theme $theme): void
    {
        $sliceCount = count($chart->slices);
        $showsLegend = null !== $this->layout->legend;
        // The legend takes a column on the right of a wide chart, and two columns of rows
        // under or above the disc otherwise.
        $beside = match ($this->layout->legend) {
            LegendPosition::Right => true,
            LegendPosition::Top, LegendPosition::Bottom => false,
            default => $this->width($chart) >= 520.0,
        };
        $valueX = self::PIE_LEGEND_VALUE_X;
        $frameBuilder = new FrameBuilder();
        $frame = $frameBuilder->pie($this->width($chart), $this->height($chart), $beside ? 1 : (int) ceil($sliceCount / 2.0), $beside, $this->layout);
        $plot = $frame->plot;
        // The disc is the largest that fits the plot, centered in it.
        $centerX = $plot->x + $plot->width / 2.0;
        $centerY = $plot->y + $plot->height / 2.0;
        $radius = min($plot->width, $plot->height) / 2.0;

        $this->renderTitle($builder, $plot->x, $frame->titleBaseline, $chart->title(), $theme);

        if (!$showsLegend) {
            $radius = max(self::PIE_MINIMUM_RADIUS, $radius);
            $legendX = 0.0;
            $legendY = 0.0;
        } elseif ($beside) {
            // The legend column is centered on the disc.
            $column = $frameBuilder->pieLegendColumn($this->width($chart), $frame, $this->layout);
            $legendX = $column->x;
            $valueX = min(self::PIE_LEGEND_VALUE_X, $column->width);
            $legendY = $centerY - ($sliceCount - 1) * 15.0;
            if ($column->y > $legendY - self::PIE_LEGEND_ASCENT || $column->bottom() < $legendY + ($sliceCount - 1) * 30.0 + self::PIE_LEGEND_DESCENT) {
                throw $this->tooSmall('The pie chart has too many slices for its height. Increase its height or reduce its slices.');
            }
        } else {
            if (self::PIE_MINIMUM_RADIUS_WITH_LEGEND > $radius) {
                throw $this->tooSmall('The pie chart has too many slices for its dimensions. Increase its size or reduce its slices.');
            }
            $legendX = $plot->x;
            $legendY = LegendPosition::Top === $this->layout->legend ? $frame->legendBaseline : $frame->categoryBaseline;
        }

        $innerRadius = $radius * $chart->innerRadiusRatio;
        $angle = -M_PI / 2.0;
        $total = $chart->total();

        // Two columns of rows share the width of the plot and the overhang past it: an item
        // mark, its label, and its percentage ending at the end of that room.
        $rowRoom = $plot->width + FrameBuilder::PIE_ROW_OVERHANG;
        $secondColumnX = $rowRoom / 2.0 + 9.5;
        $rowValueX = $rowRoom / 2.0 - 9.5;

        foreach ($showsLegend ? $chart->slices : [] as $slice) {
            $availableLabelWidth = $beside ? $valueX - 31.0 : $rowValueX - 24.0;
            if (6.5 * mb_strlen($slice->label) > $availableLabelWidth) {
                throw $this->tooSmall(sprintf('Pie legend label "%s" is too wide for the chart.', $slice->label));
            }
        }

        foreach ($chart->slices as $sliceIndex => $slice) {
            $ratio = $slice->value / $total;
            $endAngle = $angle + 2.0 * M_PI * $ratio;
            $color = $slice->color ?? $theme->colorAt($sliceIndex);

            $this->addSlicePath(
                $builder,
                $this->geometry->pieSlice($centerX, $centerY, $radius, $innerRadius, $angle, $endAngle),
                $color,
                $theme->backgroundColor,
                $slice,
                $ratio,
            );

            if (!$showsLegend) {
                $angle = $endAngle;

                continue;
            }

            if ($beside) {
                $itemX = $legendX;
                $itemY = $legendY + $sliceIndex * 30.0;
            } else {
                $itemX = $legendX + ($sliceIndex % 2) * $secondColumnX;
                $itemY = $legendY + intdiv($sliceIndex, 2) * FrameBuilder::PIE_LEGEND_ROW;
            }

            $this->addRect($builder, $itemX, $itemY - 7.0, 12.0, 4.0, $color, 2.0, 'atelier-chart__pie-legend-mark');
            $this->addText(
                $builder,
                $itemX + 19.0,
                $itemY,
                $slice->label,
                $theme->textColor,
                11.0,
                'start',
                600,
                'atelier-chart__pie-label',
            );
            $this->addText(
                $builder,
                $itemX + ($beside ? $valueX : $rowValueX),
                $itemY,
                $this->compactNumber($ratio * 100.0).'%',
                $theme->mutedTextColor,
                10.5,
                'end',
                500,
                'atelier-chart__pie-value',
            );

            $angle = $endAngle;
        }

        if ($chart->isDonut()) {
            $this->addText(
                $builder,
                $centerX,
                $centerY - 2.0,
                $this->formatValue($total),
                $theme->textColor,
                25.0,
                'middle',
                650,
                'atelier-chart__donut-total',
            );
            $this->addText(
                $builder,
                $centerX,
                $centerY + 16.0,
                'total',
                $theme->mutedTextColor,
                10.0,
                'middle',
                500,
                'atelier-chart__donut-total-label',
            );
        }
    }

    private function renderPointChart(Builder $builder, PointChart $chart, Theme $theme): void
    {
        // A point on a bound of the domain reaches past the plot by its radius and half its stroke.
        $mark = PointChartKind::Bubble === $chart->kind ? $this->geometry->bubbleRadius(1.0, 1.0) + 1.0 : 5.5 + 2.5 / 2.0;
        $legendRows = $this->showsSeriesLegend($chart->series) ? $this->legendRows($chart->series, (new FrameBuilder())->cartesianWidth($this->width($chart), $this->layout, true, $mark)) : 0;
        $frame = (new FrameBuilder())->cartesian($this->width($chart), $this->height($chart), $legendRows, $this->layout, numericX: true, mark: $mark);
        $xScale = LinearScale::forValues($chart->xValues(), $frame->plot->x, $frame->plot->right(), domain: $chart->xDomain);
        $yScale = LinearScale::forValues($chart->yValues(), $frame->plot->bottom(), $frame->plot->y, domain: $chart->yDomain);

        $this->renderTitle($builder, $frame->plot->x, $frame->titleBaseline, $chart->title(), $theme);

        if ($this->showsSeriesLegend($chart->series)) {
            $this->renderPointLegend($builder, $chart->series, $frame, $theme);
        }

        foreach ($yScale->ticks() as $tick) {
            $y = $yScale->map($tick);
            $baseline = abs($tick) < 1e-9;
            $this->addLine(
                $builder,
                $frame->plot->x,
                $y,
                $frame->plot->right(),
                $y,
                $baseline ? $theme->axisColor : $theme->gridColor,
                $baseline ? 1.25 : 1.0,
                $baseline ? 'atelier-chart__baseline' : 'atelier-chart__grid-line',
            );
            $this->addText(
                $builder,
                $frame->plot->x - 11.0,
                $y + 4.0,
                $this->formatValue($tick),
                $theme->mutedTextColor,
                10.5,
                'end',
                400,
                'atelier-chart__tick-label',
            );
        }

        foreach ($xScale->ticks() as $tick) {
            $x = $xScale->map($tick);
            $baseline = abs($tick) < 1e-9;
            $this->addLine(
                $builder,
                $x,
                $frame->plot->y,
                $x,
                $frame->plot->bottom(),
                $baseline ? $theme->axisColor : $theme->gridColor,
                $baseline ? 1.25 : 1.0,
                $baseline ? 'atelier-chart__baseline' : 'atelier-chart__grid-line',
            );
            $this->addText(
                $builder,
                $x,
                $frame->plot->bottom() + 24.0,
                $this->formatValue($tick),
                $theme->mutedTextColor,
                10.5,
                'middle',
                400,
                'atelier-chart__tick-label',
            );
        }

        if (null !== $chart->yLabel) {
            $this->addText(
                $builder,
                $frame->plot->x,
                $frame->plot->y - 10.0,
                $chart->yLabel,
                $theme->mutedTextColor,
                10.5,
                'start',
                600,
                'atelier-chart__axis-label',
            );
        }
        if (null !== $chart->xLabel) {
            $this->addText(
                $builder,
                $frame->plot->right(),
                $frame->categoryBaseline + FrameBuilder::AXIS_NAME_ROW,
                $chart->xLabel,
                $theme->mutedTextColor,
                10.5,
                'end',
                600,
                'atelier-chart__axis-label',
            );
        }

        $maximumSize = max($chart->sizes());

        foreach ($chart->series as $seriesIndex => $series) {
            $color = $series->color ?? $theme->colorAt($seriesIndex);

            foreach ($series->points as $point) {
                $radius = PointChartKind::Bubble === $chart->kind
                    ? $this->geometry->bubbleRadius($point->size, $maximumSize)
                    : 5.5;
                $this->addPointMark(
                    $builder,
                    $xScale->map($point->x),
                    $yScale->map($point->y),
                    $radius,
                    $color,
                    $theme,
                    $series,
                    $point,
                    PointChartKind::Bubble === $chart->kind,
                );
            }
        }
    }

    /**
     * @param non-empty-list<PointSeries> $series
     */
    private function renderPointLegend(Builder $builder, array $series, PlotFrame $frame, Theme $theme): void
    {
        $x = $frame->plot->x;
        $baseline = $frame->legendBaseline;

        foreach ($series as $seriesIndex => $pointSeries) {
            $itemWidth = $this->legendItemWidth($pointSeries->name);
            if ($x > $frame->plot->x && $x + $itemWidth > $frame->plot->right()) {
                $x = $frame->plot->x;
                $baseline += FrameBuilder::LEGEND_ROW;
            }
            $color = $pointSeries->color ?? $theme->colorAt($seriesIndex);
            $this->addCircle($builder, $x + 5.0, $baseline - 6.0, 4.0, $color, $color, 0.0, 'atelier-chart__legend-mark');
            $this->addText(
                $builder,
                $x + 16.0,
                $baseline,
                $pointSeries->name,
                $theme->mutedTextColor,
                11.0,
                'start',
                500,
                'atelier-chart__legend-label',
            );
            $x += $itemWidth;
        }
    }

    private function renderGauge(Builder $builder, Gauge $chart, Theme $theme): void
    {
        $series = $chart->series();
        $seriesCount = count($series);
        $showsLegend = null !== $this->layout->legend && 1 < $seriesCount;
        $frame = (new FrameBuilder())->gauge($this->width($chart), $this->height($chart), $showsLegend ? 1 : 0, $this->layout);
        $plot = $frame->plot;
        // The arc thickens with its radius. The gauge is the largest whose arc and bounds fit the
        // plot, centered in it.
        [$thickness, $minimumStroke] = 1 === $seriesCount ? [0.15, 14.0] : [0.11, 12.0];
        $radius = $this->gaugeRadius($plot->width, $plot->height, $thickness, $minimumStroke);
        $strokeWidth = max($minimumStroke, $radius * $thickness);
        $boundOffset = max(self::GAUGE_BOUND_OFFSET, $strokeWidth / 2.0 + self::GAUGE_BOUND_GAP);
        [$above, $below] = $this->gaugeExtent($radius, $strokeWidth);
        $centerX = $plot->x + $plot->width / 2.0;
        $centerY = $plot->y + ($plot->height - $above - $below) / 2.0 + $above;
        $boundY = $centerY + $boundOffset;
        $radiusStep = $strokeWidth + 9.0;
        $valueLabel = $this->formatValue($chart->value).$chart->unit;
        $labelLift = 1 === $seriesCount ? 18.0 : 12.0;
        // The value label sits inside the innermost arc: its farthest corner, at an estimated
        // 0.6 em per character and a 0.72 em cap height, must stay inside the arc's inner edge.
        $labelReach = hypot(0.3 * self::GAUGE_LABEL_SIZE * mb_strlen($valueLabel), $labelLift + 0.72 * self::GAUGE_LABEL_SIZE);
        if ($labelReach > $radius - ($seriesCount - 1) * $radiusStep - $strokeWidth / 2.0) {
            throw $this->tooSmall('The gauge is too small for its arcs and value label. Increase its size or reduce its series.');
        }
        $columnWidth = $plot->width / $seriesCount;

        if ($showsLegend) {
            foreach ($series as $gaugeSeries) {
                $label = $gaugeSeries->name.' '.$this->formatValue($gaugeSeries->value).$chart->unit;
                if (18.0 + 6.5 * mb_strlen($label) > $columnWidth) {
                    throw $this->tooSmall('The gauge legend is too wide for the chart. Increase its width or shorten its labels.');
                }
            }
        }

        $this->renderTitle($builder, $plot->x, $frame->titleBaseline, $chart->title(), $theme);
        foreach ($series as $seriesIndex => $gaugeSeries) {
            $seriesRadius = $radius - $seriesIndex * $radiusStep;
            $color = $gaugeSeries->color ?? $theme->colorAt($seriesIndex);
            $ratio = $chart->ratioFor($gaugeSeries);
            $this->addPath(
                $builder,
                $this->geometry->gaugeArc($centerX, $centerY, $seriesRadius, 1.0),
                'none',
                $theme->gridColor,
                $strokeWidth,
                null,
                'atelier-chart__gauge-track',
            );

            if ($ratio > 0.0) {
                $this->addPath(
                    $builder,
                    $this->geometry->gaugeArc($centerX, $centerY, $seriesRadius, $ratio),
                    'none',
                    $color,
                    $strokeWidth,
                    null,
                    'atelier-chart__gauge-value',
                );
            }

            if ($showsLegend) {
                $legendX = $plot->x + $seriesIndex * $columnWidth;
                $this->addRect(
                    $builder,
                    $legendX,
                    $frame->legendBaseline - 7.0,
                    12.0,
                    4.0,
                    $color,
                    2.0,
                    'atelier-chart__gauge-legend-mark',
                );
                $this->addText(
                    $builder,
                    $legendX + 18.0,
                    $frame->legendBaseline,
                    $gaugeSeries->name.' '.$this->formatValue($gaugeSeries->value).$chart->unit,
                    $theme->mutedTextColor,
                    10.5,
                    'start',
                    600,
                    'atelier-chart__gauge-series-label',
                );
            }
        }

        $this->addText(
            $builder,
            $centerX,
            $centerY - $labelLift,
            $valueLabel,
            $theme->textColor,
            self::GAUGE_LABEL_SIZE,
            'middle',
            650,
            'atelier-chart__gauge-label',
        );
        $this->addText(
            $builder,
            $centerX - $radius,
            $boundY,
            $this->formatValue($chart->minimum),
            $theme->mutedTextColor,
            10.5,
            'start',
            500,
            'atelier-chart__gauge-bound',
        );
        $this->addText(
            $builder,
            $centerX + $radius,
            $boundY,
            $this->formatValue($chart->maximum),
            $theme->mutedTextColor,
            10.5,
            'end',
            500,
            'atelier-chart__gauge-bound',
        );
    }

    /**
     * The largest radius whose gauge, stroke and bounds included, fits the given room. The
     * stroke thickens with the radius, max($minimumStroke, $radius * $thickness), so the
     * radius is found by halving the interval that holds it.
     */
    private function gaugeRadius(float $width, float $height, float $thickness, float $minimumStroke): float
    {
        $fits = function (float $radius) use ($width, $height, $thickness, $minimumStroke): bool {
            $strokeWidth = max($minimumStroke, $radius * $thickness);
            [$above, $below] = $this->gaugeExtent($radius, $strokeWidth);

            return 2.0 * $radius + $strokeWidth <= $width && $above + $below <= $height;
        };
        $low = 0.0;
        $high = $width / 2.0;

        for ($step = 0; 40 > $step; ++$step) {
            $middle = ($low + $high) / 2.0;
            if ($fits($middle)) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }

    /**
     * How far a gauge reaches above and below its center: the outer edge of its stroke above,
     * and below the ends of the stroke or, when the axes show, the baseline of the bounds.
     *
     * @return array{float, float}
     */
    private function gaugeExtent(float $radius, float $strokeWidth): array
    {
        $bounds = max(self::GAUGE_BOUND_OFFSET, $strokeWidth / 2.0 + self::GAUGE_BOUND_GAP);

        return [$radius + $strokeWidth / 2.0, $this->layout->axes ? max($strokeWidth / 2.0, $bounds) : $strokeWidth / 2.0];
    }

    private function renderSparkline(Builder $builder, Sparkline $chart, Theme $theme): void
    {
        $height = $this->height($chart);
        $left = 8.0;
        $right = $this->width($chart) - 8.0;
        $labelsVisible = $height >= 48.0;
        $top = $labelsVisible ? 7.0 : 4.0;
        $bottom = $height - ($labelsVisible ? 18.0 : 4.0);
        $scale = LinearScale::forValues($chart->values, $bottom, $top, 4, domain: \Atelier\Chart\Scale\Domain::automatic());
        $step = ($right - $left) / (count($chart->values) - 1);
        $color = $chart->color ?? $theme->colorAt(0);
        $path = '';

        foreach ($chart->values as $index => $value) {
            $x = $left + $index * $step;
            $y = $scale->map($value);
            $path .= (0 === $index ? 'M ' : ' L ').$this->format($x).' '.$this->format($y);
        }

        $mean = array_sum($chart->values) / count($chart->values);
        $this->addLine($builder, $left, $scale->map($mean), $right, $scale->map($mean), $theme->gridColor, 1.0, 'atelier-chart__sparkline-guide');
        $areaPath = 'M '.$this->format($left).' '.$this->format($bottom)
            .' L '.substr($path, 2)
            .' L '.$this->format($right).' '.$this->format($bottom).' Z';
        $this->addPath($builder, $areaPath, $color, null, 0.0, 0.12, 'atelier-chart__sparkline-area');
        $this->addPath($builder, $path, 'none', $color, 2.5, null, 'atelier-chart__sparkline');
        $this->addCircle(
            $builder,
            $left,
            $scale->map($chart->values[0]),
            2.75,
            $theme->backgroundColor,
            $color,
            2.0,
            'atelier-chart__sparkline-start',
        );
        $lastIndex = count($chart->values) - 1;
        $this->addCircle(
            $builder,
            $right,
            $scale->map($chart->values[$lastIndex]),
            3.5,
            $theme->backgroundColor,
            $color,
            2.0,
            'atelier-chart__sparkline-end',
        );

        if ($labelsVisible) {
            $this->addText(
                $builder,
                $left,
                $height - 4.0,
                $this->formatValue($chart->values[0]),
                $theme->mutedTextColor,
                9.0,
                'start',
                500,
                'atelier-chart__sparkline-value',
            );
            $this->addText(
                $builder,
                $right,
                $height - 4.0,
                $this->formatValue($chart->values[$lastIndex]),
                $theme->textColor,
                9.0,
                'end',
                650,
                'atelier-chart__sparkline-value',
            );
        }
    }

    private function addSlicePath(
        Builder $builder,
        string $data,
        string $fill,
        string $stroke,
        Slice $slice,
        float $ratio,
    ): void {
        $builder->path();
        $builder->attr('d', $data);
        $builder->attr('fill', $fill);
        $builder->attr('stroke', $stroke);
        $builder->attr('stroke-width', '2');
        $builder->attr('stroke-linejoin', 'round');
        $this->addClass($builder, 'atelier-chart__pie-slice');
        $this->addData($builder, 'data-label', $slice->label);
        $this->addData($builder, 'data-value', $this->serializeValue($slice->value));
        $this->addData($builder, 'data-ratio', $this->serializeValue($ratio));
        $builder->end();
    }

    private function addPointMark(
        Builder $builder,
        float $x,
        float $y,
        float $radius,
        string $color,
        Theme $theme,
        PointSeries $series,
        Point $point,
        bool $bubble,
    ): void {
        $builder->circle($this->round($x), $this->round($y), $this->round($radius));
        $builder->attr('fill', $color);
        $builder->attr('fill-opacity', $bubble ? '0.55' : '0.9');
        $builder->attr('stroke', $bubble ? $color : $theme->backgroundColor);
        $builder->attr('stroke-width', $bubble ? '2' : '2.5');
        $this->addClass($builder, $bubble ? 'atelier-chart__bubble-point' : 'atelier-chart__plot-point');
        $this->addData($builder, 'data-series', $series->name);
        $this->addData($builder, 'data-x', $this->serializeValue($point->x));
        $this->addData($builder, 'data-y', $this->serializeValue($point->y));
        $this->addData($builder, 'data-size', $this->serializeValue($point->size));
        $builder->end();
    }

    private function addRect(
        Builder $builder,
        float $x,
        float $y,
        float $width,
        float $height,
        string $fill,
        float $radius,
        string $class,
        ?Series $series = null,
        ?string $category = null,
        ?float $value = null,
    ): void {
        $builder->rect($this->round($x), $this->round($y), $this->round($width), $this->round($height), $this->round($radius));
        $builder->attr('fill', $fill);
        $this->addClass($builder, $class);
        $this->addDatumAttributes($builder, $series, $category, $value);
        $builder->end();
    }

    private function addCircle(
        Builder $builder,
        float $cx,
        float $cy,
        float $radius,
        string $fill,
        string $stroke,
        float $strokeWidth,
        string $class,
        ?Series $series = null,
        ?string $category = null,
        ?float $value = null,
    ): void {
        $builder->circle($this->round($cx), $this->round($cy), $this->round($radius));
        $builder->attr('fill', $fill);
        $builder->attr('stroke', $stroke);
        $builder->attr('stroke-width', $this->format($strokeWidth));
        $this->addClass($builder, $class);
        $this->addDatumAttributes($builder, $series, $category, $value);
        $builder->end();
    }

    private function addLine(
        Builder $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        string $stroke,
        float $strokeWidth,
        string $class,
    ): void {
        if ($this->omits($class)) {
            return;
        }
        $builder->line($this->round($x1), $this->round($y1), $this->round($x2), $this->round($y2));
        $builder->attr('stroke', $stroke);
        $builder->attr('stroke-width', $this->format($strokeWidth));
        $this->addClass($builder, $class);
        $builder->end();
    }

    private function addPath(
        Builder $builder,
        string $data,
        string $fill,
        ?string $stroke,
        float $strokeWidth,
        ?float $opacity,
        string $class,
        ?Series $series = null,
        ?string $dashPattern = null,
    ): void {
        if ($this->omits($class)) {
            return;
        }
        $builder->path();
        $builder->attr('d', $data);
        $builder->attr('fill', $fill);
        $this->addClass($builder, $class);
        if (null !== $stroke) {
            $builder->attr('stroke', $stroke);
            $builder->attr('stroke-width', $this->format($strokeWidth));
            $builder->attr('stroke-linecap', 'round');
            $builder->attr('stroke-linejoin', 'round');
        }
        if (null !== $opacity) {
            $builder->attr('opacity', $this->format($opacity));
        }
        if (null !== $dashPattern) {
            $builder->attr('stroke-dasharray', $dashPattern);
        }
        $this->addDatumAttributes($builder, $series, null, null);
        $builder->end();
    }

    private function addActivityCell(
        Builder $builder,
        float $x,
        float $y,
        float $width,
        float $height,
        string $fill,
        float $opacity,
        float $radius,
        string $class,
        ActivityChart $chart,
        ActivityCell $cell,
    ): void {
        $builder->rect($this->round($x), $this->round($y), $this->round($width), $this->round($height), $this->round($radius));
        $builder->attr('fill', $fill);
        $builder->attr('fill-opacity', $this->format($opacity));
        $this->addClass($builder, $class);
        $this->addData($builder, 'data-series', $chart->seriesName);
        $this->addData($builder, 'data-category', $cell->category);
        $this->addData($builder, 'data-value', $this->serializeValue($cell->value));
        if (null !== $cell->label) {
            $this->addData($builder, 'data-label', $cell->label);
        }
        $builder->end();
    }

    private function addStripSegment(
        Builder $builder,
        float $x,
        float $y,
        float $width,
        float $height,
        string $fill,
        StripSegment $segment,
        float $ratio,
    ): void {
        $builder->rect($x, $y, $width, $height, 0.0);
        $builder->attr('fill', $fill);
        $this->addClass($builder, 'atelier-chart__strip-segment');
        $this->addData($builder, 'data-label', $segment->label);
        $this->addData($builder, 'data-weight', $this->serializeValue($segment->weight));
        $this->addData($builder, 'data-ratio', $this->serializeValue($ratio));
        $builder->end();
    }

    /**
     * The smallest step between drawn category labels that keeps them apart when each gets
     * the width of the longest. The keys of the layout decide whether it applies.
     *
     * @param non-empty-list<string> $categories
     */
    private function categoryStep(array $categories, float $bandWidth): int
    {
        $labelWidth = self::CATEGORY_CHARACTER_WIDTH * max(array_map(mb_strlen(...), $categories)) + self::CATEGORY_LABEL_GAP;

        return $this->stepFor($labelWidth, $bandWidth);
    }

    /** The smallest step between the category labels stacked in the rows of a horizontal bar chart. */
    private function categoryRowStep(float $bandHeight): int
    {
        return $this->stepFor(self::CATEGORY_LABEL_HEIGHT, $bandHeight);
    }

    private function stepFor(float $labelSize, float $bandSize): int
    {
        return 0.0 < $bandSize ? max(1, (int) ceil($labelSize / $bandSize)) : 1;
    }

    /** A category label, when the keys of the layout draw it. */
    private function addCategoryLabel(Builder $builder, float $x, float $y, string $category, int $index, int $step, string $anchor, Theme $theme): void
    {
        $label = $this->layout->keys->label($category, $index, $step);
        if (null === $label) {
            return;
        }

        $this->addText($builder, $x, $y, $label, $theme->mutedTextColor, 11.0, $anchor, 500, 'atelier-chart__category-label');
    }

    /** The width of the canvas: the layout's, or the chart's own. */
    private function width(ChartModel $chart): float
    {
        return $this->layout->size->width ?? $chart->width();
    }

    /** The height of the canvas: the layout's, or the chart's own. */
    private function height(ChartModel $chart): float
    {
        return $this->layout->size->height ?? $chart->height();
    }

    /** Whether value labels are drawn: as the layout sets them, or as the chart does. A radar keeps its own. */
    private function showsValues(CartesianChart|StackedBarChart|DivergingBarChart $chart): bool
    {
        if ($chart instanceof CartesianChart && ChartKind::Radar === $chart->kind) {
            return $chart->showValues;
        }

        return $this->layout->values ?? $chart->showValues;
    }

    /**
     * The direction of the bars: as the layout sets it, or as the chart does. Only the bar
     * kind of a cartesian chart turns; lines and areas stay vertical.
     */
    private function orientation(CartesianChart|StackedBarChart|DivergingBarChart $chart): BarOrientation
    {
        if ($chart instanceof CartesianChart) {
            return ChartKind::Bar === $chart->kind ? ($this->layout->orientation ?? BarOrientation::Vertical) : BarOrientation::Vertical;
        }

        return $this->layout->orientation ?? $chart->orientation;
    }

    /** A sizing error; with a padding set, it names the padding as room to give back. */
    private function tooSmall(string $message): InvalidArgumentException
    {
        if (null !== $this->layout->padding) {
            $message = rtrim($message, '.').', or reduce its padding.';
        }

        return new InvalidArgumentException($message);
    }

    /** The visible title; hidden by the layout, it stays the accessible name of the SVG. */
    private function renderTitle(Builder $builder, float $x, float $y, string $title, Theme $theme): void
    {
        if (null === $this->layout->title) {
            return;
        }

        $this->addText($builder, $x, $y, $title, $theme->textColor, 18.0, 'start', 600, 'atelier-chart__title');
    }

    private function addText(
        Builder $builder,
        float $x,
        float $y,
        string $text,
        string $fill,
        float $fontSize,
        string $anchor,
        int $fontWeight,
        string $class,
    ): void {
        if ($this->omits($class)) {
            return;
        }
        $builder->text($this->round($x), $this->round($y), $text);
        $builder->attr('fill', $fill);
        $builder->attr('font-size', $this->format($fontSize));
        $builder->attr('font-weight', (string) $fontWeight);
        $builder->attr('text-anchor', $anchor);
        $this->addClass($builder, $class);
        $builder->end();
    }

    /** Whether the layout leaves out the element of this class. */
    private function omits(string $class): bool
    {
        return !$this->layout->axes && \in_array($class, self::AXIS_CLASSES, true);
    }

    private function addClass(Builder $builder, string $class): void
    {
        if ($this->options->classes) {
            $builder->attr('class', $class);
        }
    }

    private function addData(Builder $builder, string $name, string $value): void
    {
        if ($this->options->dataAttributes) {
            $builder->attr($name, $value);
        }
    }

    private function addDatumAttributes(
        Builder $builder,
        ?Series $series,
        ?string $category,
        ?float $value,
    ): void {
        if (null !== $series) {
            $this->addData($builder, 'data-series', $series->name);
        }
        if (null !== $category) {
            $this->addData($builder, 'data-category', $category);
        }
        if (null !== $value) {
            $this->addData($builder, 'data-value', $this->serializeValue($value));
        }
    }

    private function formatValue(float $value): string
    {
        return $this->valueFormatter->format($value);
    }

    private function compactNumber(float $value): string
    {
        if (abs($value - round($value)) < 1e-9) {
            return number_format($value, 0, '.', '');
        }

        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    /**
     * A series legend shows when the layout allows it and more than one series needs telling apart.
     *
     * @param list<Series|PointSeries> $series
     */
    private function showsSeriesLegend(array $series): bool
    {
        return null !== $this->layout->legend && count($series) > 1;
    }

    /**
     * @param non-empty-list<Series|PointSeries> $series
     */
    private function legendRows(array $series, float $availableWidth): int
    {
        $rows = 1;
        $used = 0.0;

        foreach ($series as $item) {
            $width = $this->legendItemWidth($item->name);
            if ($width > $availableWidth) {
                throw $this->tooSmall(sprintf('Legend label "%s" is too wide for the chart.', $item->name));
            }
            if ($used > 0.0 && $used + $width > $availableWidth) {
                ++$rows;
                $used = 0.0;
            }
            $used += $width;
        }

        return $rows;
    }

    private function legendItemWidth(string $label): float
    {
        return 35.0 + max(36.0, 6.5 * mb_strlen($label));
    }

    private function round(float $value): float
    {
        // Normalize arithmetic noise before rounding coordinates across PHP versions.
        return round(round($value, 10), 2);
    }

    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($this->round($value), 2, '.', ''), '0'), '.');
    }

    private function serializeValue(float $value): string
    {
        return Number::serialize($value);
    }
}
