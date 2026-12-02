<?php

declare(strict_types=1);

namespace Atelier\Chart;

use Atelier\Chart\Builder\ActivityChartBuilder;
use Atelier\Chart\Builder\CartesianChartBuilder;
use Atelier\Chart\Builder\DivergingBarChartBuilder;
use Atelier\Chart\Builder\GaugeBuilder;
use Atelier\Chart\Builder\PieChartBuilder;
use Atelier\Chart\Builder\PointChartBuilder;
use Atelier\Chart\Builder\SparklineBuilder;
use Atelier\Chart\Builder\StackedBarChartBuilder;
use Atelier\Chart\Builder\StripChartBuilder;
use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Formatter\ValueFormatterInterface;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Model\ChartKind;
use Atelier\Chart\Model\ChartModel;
use Atelier\Chart\Model\PointChartKind;
use Atelier\Chart\Renderer\Svg\SvgRenderer;
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;
use Atelier\Chart\Theme\Theme;
use Atelier\Svg\Document;

/**
 * @phpstan-type ChartOptionsArray array{
 *     theme?: Theme,
 *     layout?: ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool},
 *     attributes?: SvgRenderOptions|array{classes?: bool, dataAttributes?: bool},
 *     formatter?: ValueFormatterInterface,
 * }
 */
final class Chart
{
    private function __construct()
    {
    }

    public static function bar(): CartesianChartBuilder
    {
        return new CartesianChartBuilder(ChartKind::Bar);
    }

    public static function line(): CartesianChartBuilder
    {
        return new CartesianChartBuilder(ChartKind::Line);
    }

    public static function area(): CartesianChartBuilder
    {
        return new CartesianChartBuilder(ChartKind::Area);
    }

    public static function radar(): CartesianChartBuilder
    {
        return new CartesianChartBuilder(ChartKind::Radar);
    }

    public static function pie(): PieChartBuilder
    {
        return new PieChartBuilder(0.0);
    }

    public static function donut(): PieChartBuilder
    {
        return new PieChartBuilder(0.58);
    }

    public static function scatter(): PointChartBuilder
    {
        return new PointChartBuilder(PointChartKind::Scatter);
    }

    public static function bubble(): PointChartBuilder
    {
        return new PointChartBuilder(PointChartKind::Bubble);
    }

    public static function stackedBar(): StackedBarChartBuilder
    {
        return new StackedBarChartBuilder();
    }

    public static function divergingBar(): DivergingBarChartBuilder
    {
        return new DivergingBarChartBuilder();
    }

    public static function activity(): ActivityChartBuilder
    {
        return new ActivityChartBuilder();
    }

    public static function strip(): StripChartBuilder
    {
        return new StripChartBuilder();
    }

    public static function gauge(float $value): GaugeBuilder
    {
        return new GaugeBuilder($value);
    }

    /**
     * @param non-empty-list<int|float> $values
     */
    public static function sparkline(array $values): SparklineBuilder
    {
        return new SparklineBuilder($values);
    }

    /**
     * Renders a chart as SVG markup.
     *
     * Every setting fits in one ChartOptions, passed second, or as an array with its keys.
     * The former signature keeps working: a lone Theme second, a formatter third, the
     * SvgRenderOptions fourth, by position or by name. Each of them replaces the matching
     * value of the ChartOptions.
     *
     * @param ChartOptions|Theme|ChartOptionsArray|null                                    $theme   every option, or the theme alone
     * @param ChartOptions|SvgRenderOptions|ChartOptionsArray|null                         $options every option, or the SVG attributes alone
     * @param ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool}|null $layout
     */
    public static function render(
        ChartModel $model,
        ChartOptions|Theme|array|null $theme = null,
        ?ValueFormatterInterface $formatter = null,
        ChartOptions|SvgRenderOptions|array|null $options = null,
        ChartLayout|array|null $layout = null,
    ): string {
        $resolved = self::options($theme, $formatter, $options, $layout);

        return self::renderer($resolved)->render($model, $resolved->theme);
    }

    /**
     * Renders a chart as an atelier/svg Document, with the arguments of render().
     *
     * @param ChartOptions|Theme|ChartOptionsArray|null                                    $theme
     * @param ChartOptions|SvgRenderOptions|ChartOptionsArray|null                         $options
     * @param ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool}|null $layout
     */
    public static function renderDocument(
        ChartModel $model,
        ChartOptions|Theme|array|null $theme = null,
        ?ValueFormatterInterface $formatter = null,
        ChartOptions|SvgRenderOptions|array|null $options = null,
        ChartLayout|array|null $layout = null,
    ): Document {
        $resolved = self::options($theme, $formatter, $options, $layout);

        return self::renderer($resolved)->renderToDocument($model, $resolved->theme);
    }

    /**
     * @param ChartOptions|Theme|ChartOptionsArray|null                                    $theme
     * @param ChartOptions|SvgRenderOptions|ChartOptionsArray|null                         $options
     * @param ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool}|null $layout
     */
    private static function options(
        ChartOptions|Theme|array|null $theme,
        ?ValueFormatterInterface $formatter,
        ChartOptions|SvgRenderOptions|array|null $options,
        ChartLayout|array|null $layout,
    ): ChartOptions {
        $bases = array_values(array_filter([$theme, $options], static fn (mixed $value): bool => $value instanceof ChartOptions || \is_array($value)));
        if (1 < \count($bases)) {
            throw new InvalidArgumentException('Pass the chart options once, as the second argument or as $options.');
        }

        $base = $bases[0] ?? new ChartOptions();

        return (\is_array($base) ? ChartOptions::fromArray($base) : $base)->with(
            $theme instanceof Theme ? $theme : null,
            $layout,
            $options instanceof SvgRenderOptions ? $options : null,
            $formatter,
        );
    }

    private static function renderer(ChartOptions $options): SvgRenderer
    {
        return new SvgRenderer($options->formatter, options: $options->attributes, layout: $options->layout);
    }
}
