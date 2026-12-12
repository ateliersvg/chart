<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests;

use Atelier\Chart\ChartOptions;
use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Formatter\CompactValueFormatter;
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\Keys;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Layout\TitlePosition;
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;
use Atelier\Chart\Theme\Theme;
use Atelier\Layout\Geometry\Insets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChartOptions::class)]
#[UsesClass(ChartLayout::class)]
#[UsesClass(Keys::class)]
final class ChartOptionsTest extends TestCase
{
    #[Test]
    public function startsFromTheDefaultThemeLayoutAttributesAndFormatter(): void
    {
        $options = new ChartOptions();

        self::assertEquals(Theme::default(), $options->theme);
        self::assertEquals(new ChartLayout(), $options->layout);
        self::assertEquals(new SvgRenderOptions(), $options->attributes);
        self::assertInstanceOf(CompactValueFormatter::class, $options->formatter);
        self::assertEquals($options, ChartOptions::fromArray([]));
    }

    #[Test]
    public function readsNestedArrays(): void
    {
        $options = ChartOptions::fromArray([
            'theme' => Theme::mono(),
            'layout' => ['axes' => false, 'legend' => 'bottom', 'keys' => 2, 'padding' => [8, 16]],
            'attributes' => ['dataAttributes' => true],
        ]);

        self::assertEquals(Theme::mono(), $options->theme);
        self::assertFalse($options->layout->axes);
        self::assertSame(TitlePosition::Top, $options->layout->title);
        self::assertSame(LegendPosition::Bottom, $options->layout->legend);
        self::assertEquals(Keys::every(2), $options->layout->keys);
        self::assertSame(16.0, $options->layout->padding?->left);
        self::assertTrue($options->attributes->dataAttributes);
        self::assertFalse($options->attributes->classes);
    }

    #[Test]
    public function readsLayoutObjectsInsideTheArrayForm(): void
    {
        $options = ChartOptions::fromArray(['layout' => [
            'title' => TitlePosition::Bottom,
            'legend' => LegendPosition::Bottom,
            'keys' => Keys::every(2),
            'padding' => Insets::all(4.0),
        ]]);

        self::assertSame(TitlePosition::Bottom, $options->layout->title);
        self::assertSame(LegendPosition::Bottom, $options->layout->legend);
        self::assertEquals(Keys::every(2), $options->layout->keys);
        self::assertEquals(Insets::all(4.0), $options->layout->padding);
    }

    #[Test]
    public function replacesOnlyTheGivenValues(): void
    {
        $options = new ChartOptions(Theme::mono(), new ChartLayout(title: false));
        $copy = $options->with(layout: ['legend' => false]);

        self::assertEquals(Theme::mono(), $copy->theme);
        self::assertSame(TitlePosition::Top, $copy->layout->title);
        self::assertNull($copy->layout->legend);
        self::assertEquals($options, $options->with());
    }

    #[Test]
    public function rejectsAnUnknownKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown chart option "layuot"');

        /* @phpstan-ignore argument.type */
        ChartOptions::fromArray(['layuot' => []]);
    }

    #[Test]
    public function rejectsAThemeOfAnotherType(): void
    {
        $this->expectException(InvalidArgumentException::class);

        /* @phpstan-ignore argument.type */
        ChartOptions::fromArray(['theme' => 'dark']);
    }

    #[Test]
    public function rejectsALayoutOrAttributesOfAnotherType(): void
    {
        foreach (['layout', 'attributes'] as $key) {
            try {
                /* @phpstan-ignore argument.type */
                ChartOptions::fromArray([$key => 'x']);
                self::fail('Expected an exception for '.$key);
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('"'.$key.'"', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function rejectsAFormatterOfAnotherType(): void
    {
        $this->expectException(InvalidArgumentException::class);

        /* @phpstan-ignore argument.type */
        ChartOptions::fromArray(['formatter' => 'compact']);
    }

    #[Test]
    public function rejectsAnUnknownOrNonBooleanAttribute(): void
    {
        foreach ([['class' => true], ['classes' => 'yes']] as $attributes) {
            try {
                /* @phpstan-ignore argument.type */
                ChartOptions::fromArray(['attributes' => $attributes]);
                self::fail('Expected an exception for '.json_encode($attributes));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
