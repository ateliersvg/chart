<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\Keys;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Layout\TitlePosition;
use Atelier\Chart\Model\BarOrientation;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Size;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChartLayout::class)]
#[UsesClass(Keys::class)]
final class ChartLayoutTest extends TestCase
{
    #[Test]
    public function drawsEveryPartInItsFamilyPlaceByDefault(): void
    {
        $layout = new ChartLayout();

        self::assertSame(TitlePosition::Top, $layout->title);
        self::assertSame(LegendPosition::Auto, $layout->legend);
        self::assertTrue($layout->axes);
        self::assertEquals(Keys::auto(), $layout->keys);
        self::assertNull($layout->padding);
        self::assertNull($layout->values);
        self::assertNull($layout->size);
        self::assertNull($layout->orientation);
        self::assertEquals($layout, ChartLayout::fromArray([]));
        self::assertEquals($layout, new ChartLayout(TitlePosition::Top, LegendPosition::Auto, true, Keys::auto()));
    }

    #[Test]
    public function storesAHiddenTitleOrLegendAsNull(): void
    {
        $layout = new ChartLayout(title: false, legend: false);

        self::assertNull($layout->title);
        self::assertNull($layout->legend);
        self::assertEquals($layout, ChartLayout::fromArray(['title' => false, 'legend' => false]));
    }

    #[Test]
    public function readsThePositionsFromAnArray(): void
    {
        $layout = ChartLayout::fromArray(['title' => 'bottom', 'legend' => 'right', 'axes' => false]);

        self::assertSame(TitlePosition::Bottom, $layout->title);
        self::assertSame(LegendPosition::Right, $layout->legend);
        self::assertFalse($layout->axes);
        self::assertSame(TitlePosition::Top, ChartLayout::fromArray(['title' => 'top'])->title);
        self::assertSame(LegendPosition::Auto, ChartLayout::fromArray(['legend' => 'auto'])->legend);
        self::assertSame(LegendPosition::Top, ChartLayout::fromArray(['legend' => 'top'])->legend);
        self::assertSame(LegendPosition::Bottom, ChartLayout::fromArray(['legend' => 'bottom'])->legend);
    }

    #[Test]
    public function readsTheKeysFromAnArray(): void
    {
        $label = static fn (string $key, int $index): ?string => 0 === $index ? $key : null;

        self::assertEquals(Keys::auto(), ChartLayout::fromArray(['keys' => 'auto'])->keys);
        self::assertEquals(Keys::all(), ChartLayout::fromArray(['keys' => 'all'])->keys);
        self::assertEquals(Keys::every(3), ChartLayout::fromArray(['keys' => 3])->keys);

        $keys = ChartLayout::fromArray(['keys' => $label])->keys;
        self::assertSame('Jan', $keys->label('Jan', 0));
        self::assertNull($keys->label('Feb', 1));
    }

    #[Test]
    public function readsTheValuesSizeAndOrientationFromAnArray(): void
    {
        $layout = ChartLayout::fromArray(['values' => false, 'size' => [480, 320.5], 'orientation' => 'horizontal']);

        self::assertFalse($layout->values);
        self::assertEquals(new Size(480.0, 320.5), $layout->size);
        self::assertSame(BarOrientation::Horizontal, $layout->orientation);
        self::assertTrue(ChartLayout::fromArray(['values' => true])->values);
        self::assertSame(BarOrientation::Vertical, ChartLayout::fromArray(['orientation' => 'vertical'])->orientation);
        self::assertEquals(new ChartLayout(values: false, size: new Size(480.0, 320.5), orientation: BarOrientation::Horizontal), $layout);
    }

    #[Test]
    public function takesTheOptionObjectsInAnArray(): void
    {
        $padding = new Insets(4.0, 8.0, 12.0, 16.0);
        $keys = Keys::every(2);
        $size = new Size(360.0, 280.0);
        $layout = ChartLayout::fromArray([
            'title' => TitlePosition::Bottom,
            'legend' => LegendPosition::Right,
            'keys' => $keys,
            'padding' => $padding,
            'size' => $size,
            'orientation' => BarOrientation::Horizontal,
        ]);

        self::assertSame(TitlePosition::Bottom, $layout->title);
        self::assertSame(LegendPosition::Right, $layout->legend);
        self::assertSame($keys, $layout->keys);
        self::assertSame($padding, $layout->padding);
        self::assertSame($size, $layout->size);
        self::assertSame(BarOrientation::Horizontal, $layout->orientation);
        self::assertEquals(new ChartLayout(TitlePosition::Bottom, LegendPosition::Right, true, $keys, $padding, null, $size, BarOrientation::Horizontal), $layout);
    }

    /**
     * @param int|float|list<int|float> $padding
     */
    #[Test]
    #[DataProvider('paddingShorthands')]
    public function readsThePaddingShorthandInTheCssOrder(int|float|array $padding, Insets $expected): void
    {
        self::assertEquals($expected, ChartLayout::fromArray(['padding' => $padding])->padding);
    }

    /**
     * @return iterable<string, array{int|float|list<int|float>, Insets}>
     */
    public static function paddingShorthands(): iterable
    {
        yield 'one number' => [0, new Insets(0.0, 0.0, 0.0, 0.0)];
        yield 'one float' => [12.5, new Insets(12.5, 12.5, 12.5, 12.5)];
        yield 'one value' => [[8], new Insets(8.0, 8.0, 8.0, 8.0)];
        yield 'vertical and horizontal' => [[10, 20], new Insets(10.0, 20.0, 10.0, 20.0)];
        yield 'top, horizontal, bottom' => [[10, 20, 30], new Insets(10.0, 20.0, 30.0, 20.0)];
        yield 'each side' => [[1, 2, 3, 4], new Insets(1.0, 2.0, 3.0, 4.0)];
    }

    /**
     * @param array<string, mixed> $layout
     */
    #[Test]
    #[DataProvider('invalidLayouts')]
    public function rejectsAnInvalidOptionNamingIt(array $layout, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        /* @phpstan-ignore argument.type */
        ChartLayout::fromArray($layout);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidLayouts(): iterable
    {
        yield 'unknown option' => [['legnd' => false], 'Unknown chart layout option "legnd". Use one of: title, legend, axes, keys, padding, values, size, orientation.'];
        yield 'removed key option' => [['key' => false], 'Unknown chart layout option "key".'];
        yield 'title of another type' => [['title' => 'no'], 'The chart layout option "title" must be a boolean, "top", "bottom" or a Atelier\\Chart\\Layout\\TitlePosition, "no" given.'];
        yield 'title position of the legend' => [['title' => 'right'], 'The chart layout option "title"'];
        yield 'legend of another type' => [['legend' => 1], 'The chart layout option "legend" must be a boolean, "auto", "top", "bottom", "right" or a Atelier\\Chart\\Layout\\LegendPosition, int given.'];
        yield 'unknown legend position' => [['legend' => 'left'], 'The chart layout option "legend"'];
        yield 'axes of another type' => [['axes' => 'no'], 'The chart layout option "axes" must be a boolean.'];
        yield 'title of the legend type' => [['title' => LegendPosition::Top], 'The chart layout option "title"'];
        yield 'keys of another type' => [['keys' => true], 'The chart layout option "keys" must be "auto", "all", a step, a closure or a Atelier\\Chart\\Layout\\Keys, bool given.'];
        yield 'unknown keys mode' => [['keys' => 'some'], 'The chart layout option "keys"'];
        yield 'keys step of zero' => [['keys' => 0], 'The chart layout option "keys" must be a step of 1 or more, 0 given.'];
        yield 'empty padding' => [['padding' => []], 'The chart layout option "padding" must be a number, a list of 1 to 4 numbers or a Atelier\\Layout\\Geometry\\Insets.'];
        yield 'padding of five values' => [['padding' => [1, 2, 3, 4, 5]], 'The chart layout option "padding" must be a number, a list of 1 to 4 numbers or a Atelier\\Layout\\Geometry\\Insets.'];
        yield 'padding as a map' => [['padding' => ['top' => 4]], 'The chart layout option "padding" must be a number, a list of 1 to 4 numbers or a Atelier\\Layout\\Geometry\\Insets.'];
        yield 'negative padding' => [['padding' => [4, -1]], 'The chart layout option "padding" must not be negative, -1 given.'];
        yield 'non-numeric padding' => [['padding' => [4, '8']], 'The chart layout option "padding" must hold numbers, "8" given.'];
        yield 'padding of another type' => [['padding' => 'wide'], 'The chart layout option "padding" must hold numbers, "wide" given.'];
        yield 'infinite padding' => [['padding' => INF], 'The chart layout option "padding" must hold numbers, float given.'];
        yield 'values of another type' => [['values' => 'yes'], 'The chart layout option "values" must be a boolean, "yes" given.'];
        yield 'values of null' => [['values' => null], 'The chart layout option "values" must be a boolean, null given.'];
        yield 'size of one number' => [['size' => 480], 'The chart layout option "size" must be a list of two numbers, the width and the height, or a Atelier\\Layout\\Geometry\\Size.'];
        yield 'size of three numbers' => [['size' => [480, 320, 1]], 'The chart layout option "size" must be a list of two numbers'];
        yield 'size as a map' => [['size' => ['width' => 480, 'height' => 320]], 'The chart layout option "size" must be a list of two numbers'];
        yield 'non-numeric size' => [['size' => [480, '320']], 'The chart layout option "size" must hold numbers, "320" given.'];
        yield 'infinite size' => [['size' => [INF, 320]], 'The chart layout option "size" must hold numbers, float given.'];
        yield 'size of zero' => [['size' => [480, 0]], 'The chart layout option "size" must hold positive numbers, 0 given.'];
        yield 'negative size' => [['size' => [-480, 320]], 'The chart layout option "size" must hold positive numbers, -480 given.'];
        yield 'unknown orientation' => [['orientation' => 'diagonal'], 'The chart layout option "orientation" must be "horizontal", "vertical" or a Atelier\\Chart\\Model\\BarOrientation, "diagonal" given.'];
        yield 'orientation of another type' => [['orientation' => true], 'The chart layout option "orientation" must be "horizontal", "vertical" or a Atelier\\Chart\\Model\\BarOrientation, bool given.'];
    }
}
