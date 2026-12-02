<?php

declare(strict_types=1);

namespace Atelier\Chart;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Formatter\CompactValueFormatter;
use Atelier\Chart\Formatter\ValueFormatterInterface;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;
use Atelier\Chart\Theme\Theme;

/**
 * How a chart is rendered: its theme, the parts drawn, the attributes written on the
 * SVG elements, and the formatter of its values.
 *
 * `Chart::render()` and `Chart::renderDocument()` accept it as an object, as an array
 * with the same keys, or as a lone `Theme`.
 */
final readonly class ChartOptions
{
    private const array KEYS = ['theme', 'layout', 'attributes', 'formatter'];

    public Theme $theme;

    public function __construct(
        ?Theme $theme = null,
        public ChartLayout $layout = new ChartLayout(),
        public SvgRenderOptions $attributes = new SvgRenderOptions(),
        public ValueFormatterInterface $formatter = new CompactValueFormatter(),
    ) {
        $this->theme = $theme ?? Theme::default();
    }

    /**
     * @param array{
     *     theme?: Theme,
     *     layout?: ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool},
     *     attributes?: SvgRenderOptions|array{classes?: bool, dataAttributes?: bool},
     *     formatter?: ValueFormatterInterface,
     * } $options
     */
    public static function fromArray(array $options): self
    {
        foreach (array_keys($options) as $name) {
            if (!\in_array($name, self::KEYS, true)) {
                throw new InvalidArgumentException(\sprintf('Unknown chart option "%s". Use one of: %s.', $name, implode(', ', self::KEYS)));
            }
        }

        $theme = $options['theme'] ?? null;
        $layout = $options['layout'] ?? new ChartLayout();
        $attributes = $options['attributes'] ?? new SvgRenderOptions();
        $formatter = $options['formatter'] ?? new CompactValueFormatter();

        if (null !== $theme && !$theme instanceof Theme) {
            throw new InvalidArgumentException(\sprintf('The chart option "theme" must be a %s.', Theme::class));
        }
        if (!$layout instanceof ChartLayout && !\is_array($layout)) {
            throw new InvalidArgumentException(\sprintf('The chart option "layout" must be a %s or an array.', ChartLayout::class));
        }
        if (!$attributes instanceof SvgRenderOptions && !\is_array($attributes)) {
            throw new InvalidArgumentException(\sprintf('The chart option "attributes" must be a %s or an array.', SvgRenderOptions::class));
        }
        if (!$formatter instanceof ValueFormatterInterface) {
            throw new InvalidArgumentException(\sprintf('The chart option "formatter" must be a %s.', ValueFormatterInterface::class));
        }

        return new self(
            $theme,
            \is_array($layout) ? ChartLayout::fromArray($layout) : $layout,
            \is_array($attributes) ? self::attributesFromArray($attributes) : $attributes,
            $formatter,
        );
    }

    /**
     * A copy with the given values in place of the current ones; null keeps a value.
     *
     * @param ChartLayout|array{title?: bool, legend?: bool, axes?: bool, key?: bool}|null $layout
     */
    public function with(
        ?Theme $theme = null,
        ChartLayout|array|null $layout = null,
        ?SvgRenderOptions $attributes = null,
        ?ValueFormatterInterface $formatter = null,
    ): self {
        return new self(
            $theme ?? $this->theme,
            \is_array($layout) ? ChartLayout::fromArray($layout) : ($layout ?? $this->layout),
            $attributes ?? $this->attributes,
            $formatter ?? $this->formatter,
        );
    }

    /**
     * @param array{classes?: bool, dataAttributes?: bool} $attributes
     */
    private static function attributesFromArray(array $attributes): SvgRenderOptions
    {
        foreach ($attributes as $name => $value) {
            if (!\in_array($name, ['classes', 'dataAttributes'], true)) {
                throw new InvalidArgumentException(\sprintf('Unknown chart attribute option "%s". Use one of: classes, dataAttributes.', $name));
            }
            if (!\is_bool($value)) {
                throw new InvalidArgumentException(\sprintf('The chart attribute option "%s" must be a boolean.', $name));
            }
        }

        return new SvgRenderOptions($attributes['classes'] ?? false, $attributes['dataAttributes'] ?? false);
    }
}
