<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Layout\ChartLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChartLayout::class)]
final class ChartLayoutTest extends TestCase
{
    #[Test]
    public function drawsEveryPartByDefault(): void
    {
        self::assertEquals(new ChartLayout(true, true, true, true), new ChartLayout());
        self::assertEquals(new ChartLayout(), ChartLayout::fromArray([]));
    }

    #[Test]
    public function readsTheGivenPartsFromAnArray(): void
    {
        $layout = ChartLayout::fromArray(['legend' => false, 'axes' => false]);

        self::assertTrue($layout->title);
        self::assertFalse($layout->legend);
        self::assertFalse($layout->axes);
        self::assertTrue($layout->key);
    }

    #[Test]
    public function rejectsAnUnknownPart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown chart layout option "legnd". Use one of: title, legend, axes, key.');

        ChartLayout::fromArray(['legnd' => false]);
    }

    #[Test]
    public function rejectsAValueThatIsNotABoolean(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The chart layout option "title" must be a boolean.');

        /* @phpstan-ignore argument.type */
        ChartLayout::fromArray(['title' => 'no']);
    }
}
