<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;

/**
 * The parts of a chart the renderer draws.
 *
 * Every part is drawn by default. A hidden part gives its room back to the plot.
 * The title stays the accessible name of the SVG when its visible text is hidden.
 *
 * - `title`: the visible title above the chart.
 * - `legend`: what each color stands for: series, slices, segments, gauge comparisons.
 * - `axes`: the numeric scales: tick labels, grid lines, axis names, radar levels and
 *   gauge bounds. Category labels and the zero baseline stay: they identify the marks.
 * - `key`: the intensity scale of an activity chart.
 */
final readonly class ChartLayout
{
    private const array PARTS = ['title', 'legend', 'axes', 'key'];

    public function __construct(
        public bool $title = true,
        public bool $legend = true,
        public bool $axes = true,
        public bool $key = true,
    ) {
    }

    /**
     * @param array{title?: bool, legend?: bool, axes?: bool, key?: bool} $layout
     */
    public static function fromArray(array $layout): self
    {
        foreach ($layout as $name => $value) {
            if (!\in_array($name, self::PARTS, true)) {
                throw new InvalidArgumentException(\sprintf('Unknown chart layout option "%s". Use one of: %s.', $name, implode(', ', self::PARTS)));
            }
            if (!\is_bool($value)) {
                throw new InvalidArgumentException(\sprintf('The chart layout option "%s" must be a boolean.', $name));
            }
        }

        return new self(
            $layout['title'] ?? true,
            $layout['legend'] ?? true,
            $layout['axes'] ?? true,
            $layout['key'] ?? true,
        );
    }
}
