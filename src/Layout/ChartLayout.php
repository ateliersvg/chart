<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Layout\Geometry\Insets;

/**
 * How a chart is arranged on its canvas: the parts drawn, where they sit, and the room kept
 * around them.
 *
 * Every option is optional; a chart without one renders as its family always has. An option
 * a family has no part for is ignored, so one layout can serve charts of every family.
 *
 * - `title`: the visible title, at the top or the bottom; false hides it. The title stays
 *   the accessible name of the SVG.
 * - `legend`: what each color stands for, and the intensity scale of an activity calendar;
 *   in the family's place, at the top, at the bottom, or on the right of a pie; false
 *   hides it.
 * - `axes`: the numeric scales: tick labels, grid lines, axis names, radar levels and
 *   gauge bounds. Category labels and the zero baseline stay: they identify the marks.
 * - `keys`: which category labels are drawn, and their text.
 * - `padding`: the room between the canvas edge and the chart, on each side. Scale columns
 *   and rows sit inside it. Null keeps the edges of each family.
 *
 * A hidden part gives its room back to the plot.
 *
 * @phpstan-type ChartLayoutArray array{
 *     title?: TitlePosition|bool|'top'|'bottom',
 *     legend?: LegendPosition|bool|'auto'|'top'|'bottom'|'right',
 *     axes?: bool,
 *     keys?: Keys|'auto'|'all'|int|\Closure(string, int): ?string,
 *     padding?: Insets|int|float|list<int|float>,
 * }
 */
final readonly class ChartLayout
{
    private const array OPTIONS = ['title', 'legend', 'axes', 'keys', 'padding'];

    public ?TitlePosition $title;

    public ?LegendPosition $legend;

    public Keys $keys;

    public function __construct(
        TitlePosition|bool $title = true,
        LegendPosition|bool $legend = true,
        public bool $axes = true,
        ?Keys $keys = null,
        public ?Insets $padding = null,
    ) {
        $this->title = \is_bool($title) ? ($title ? TitlePosition::Top : null) : $title;
        $this->legend = \is_bool($legend) ? ($legend ? LegendPosition::Auto : null) : $legend;
        $this->keys = $keys ?? Keys::auto();
    }

    /**
     * @param ChartLayoutArray $layout
     */
    public static function fromArray(array $layout): self
    {
        foreach (array_keys($layout) as $name) {
            if (!\in_array($name, self::OPTIONS, true)) {
                throw new InvalidArgumentException(\sprintf('Unknown chart layout option "%s". Use one of: %s.', $name, implode(', ', self::OPTIONS)));
            }
        }

        $axes = $layout['axes'] ?? true;
        if (!\is_bool($axes)) {
            throw new InvalidArgumentException('The chart layout option "axes" must be a boolean.');
        }

        return new self(
            self::title($layout['title'] ?? true),
            self::legend($layout['legend'] ?? true),
            $axes,
            \array_key_exists('keys', $layout) ? self::keys($layout['keys']) : null,
            \array_key_exists('padding', $layout) ? self::padding($layout['padding']) : null,
        );
    }

    private static function title(mixed $title): TitlePosition|bool
    {
        if (\is_bool($title) || $title instanceof TitlePosition) {
            return $title;
        }
        if (\is_string($title) && null !== $position = TitlePosition::tryFrom($title)) {
            return $position;
        }

        throw new InvalidArgumentException(\sprintf('The chart layout option "title" must be a boolean, "top", "bottom" or a %s, %s given.', TitlePosition::class, self::describe($title)));
    }

    private static function legend(mixed $legend): LegendPosition|bool
    {
        if (\is_bool($legend) || $legend instanceof LegendPosition) {
            return $legend;
        }
        if (\is_string($legend) && null !== $position = LegendPosition::tryFrom($legend)) {
            return $position;
        }

        throw new InvalidArgumentException(\sprintf('The chart layout option "legend" must be a boolean, "auto", "top", "bottom", "right" or a %s, %s given.', LegendPosition::class, self::describe($legend)));
    }

    private static function keys(mixed $keys): Keys
    {
        if ($keys instanceof Keys) {
            return $keys;
        }
        if ('auto' === $keys) {
            return Keys::auto();
        }
        if ('all' === $keys) {
            return Keys::all();
        }
        if (\is_int($keys)) {
            if (1 > $keys) {
                throw new InvalidArgumentException(\sprintf('The chart layout option "keys" must be a step of 1 or more, %d given.', $keys));
            }

            return Keys::every($keys);
        }
        if ($keys instanceof \Closure) {
            return Keys::using($keys);
        }

        throw new InvalidArgumentException(\sprintf('The chart layout option "keys" must be "auto", "all", a step, a closure or a %s, %s given.', Keys::class, self::describe($keys)));
    }

    /**
     * Reads an Insets, a number, or a list of 1 to 4 numbers in the CSS order: all sides; vertical and
     * horizontal; top, horizontal and bottom; top, right, bottom and left.
     */
    private static function padding(mixed $padding): Insets
    {
        if ($padding instanceof Insets) {
            return $padding;
        }
        $values = \is_array($padding) ? $padding : [$padding];
        if (!array_is_list($values) || [] === $values || 4 < \count($values)) {
            throw new InvalidArgumentException(\sprintf('The chart layout option "padding" must be a number, a list of 1 to 4 numbers or a %s.', Insets::class));
        }

        $sides = [];
        foreach ($values as $value) {
            if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
                throw new InvalidArgumentException(\sprintf('The chart layout option "padding" must hold numbers, %s given.', self::describe($value)));
            }
            if (0.0 > $value) {
                throw new InvalidArgumentException(\sprintf('The chart layout option "padding" must not be negative, %s given.', $value));
            }
            $sides[] = (float) $value;
        }

        [$top, $right, $bottom, $left] = match (\count($sides)) {
            1 => [$sides[0], $sides[0], $sides[0], $sides[0]],
            2 => [$sides[0], $sides[1], $sides[0], $sides[1]],
            3 => [$sides[0], $sides[1], $sides[2], $sides[1]],
            default => [$sides[0], $sides[1], $sides[2], $sides[3]],
        };

        return new Insets($top, $right, $bottom, $left);
    }

    private static function describe(mixed $value): string
    {
        return \is_string($value) ? '"'.$value.'"' : get_debug_type($value);
    }
}
