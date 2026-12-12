<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;

/**
 * Which category labels a chart draws along its category axis, and their text.
 *
 * - `auto()`: every label when they fit; otherwise every n-th one from the first, with n
 *   the smallest step that keeps them apart.
 * - `all()`: every label.
 * - `every($step)`: the labels at index 0, $step, 2 * $step...
 * - `using($label)`: the closure receives the category and its index, and returns the text to
 *   draw, or null or an empty string to draw nothing.
 *
 * A label left out stays in the accessible data summary and in the data attributes of its marks.
 */
final readonly class Keys
{
    /**
     * @param int                                   $step  0 for the step that fits
     * @param (\Closure(string, int): ?string)|null $label
     */
    private function __construct(
        private int $step,
        private ?\Closure $label = null,
    ) {
    }

    public static function auto(): self
    {
        return new self(0);
    }

    public static function all(): self
    {
        return new self(1);
    }

    public static function every(int $step): self
    {
        if (1 > $step) {
            throw new InvalidArgumentException(\sprintf('A key step must be 1 or more, %d given.', $step));
        }

        return new self($step);
    }

    /**
     * @param \Closure(string, int): ?string $label
     */
    public static function using(\Closure $label): self
    {
        return new self(1, $label);
    }

    /**
     * The text to draw for a category, or null to draw nothing.
     *
     * @param int $autoStep the smallest step that keeps the labels of this axis apart, used by auto()
     */
    public function label(string $key, int $index, int $autoStep = 1): ?string
    {
        if (null !== $this->label) {
            $text = ($this->label)($key, $index);
            if (null !== $text && !\is_string($text)) {
                throw new InvalidArgumentException(\sprintf('The keys closure must return a string or null, %s returned for "%s".', get_debug_type($text), $key));
            }

            return null === $text || '' === $text ? null : $text;
        }

        $step = 0 === $this->step ? max(1, $autoStep) : $this->step;

        return 0 === $index % $step ? $key : null;
    }
}
