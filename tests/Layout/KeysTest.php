<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Exception\InvalidArgumentException;
use Atelier\Chart\Layout\Keys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Keys::class)]
final class KeysTest extends TestCase
{
    private const array MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    #[Test]
    public function keepsEveryLabelThatFitsInAuto(): void
    {
        self::assertSame(self::MONTHS, $this->drawn(Keys::auto(), 1));
    }

    #[Test]
    public function keepsEveryNthLabelFromTheFirstWhenTheyDoNotFit(): void
    {
        self::assertSame(['Jan', 'Apr', 'Jul', 'Oct'], $this->drawn(Keys::auto(), 3));
        self::assertSame(self::MONTHS, $this->drawn(Keys::auto(), 0), 'a step under 1 draws every label');
    }

    #[Test]
    public function drawsEveryLabelWithAllWhateverTheFittingStep(): void
    {
        self::assertSame(self::MONTHS, $this->drawn(Keys::all(), 4));
    }

    #[Test]
    public function drawsTheLabelsOfAFixedStep(): void
    {
        self::assertSame(['Jan', 'Apr', 'Jul', 'Oct'], $this->drawn(Keys::every(3), 1));
        self::assertSame(['Jan', 'Apr', 'Jul', 'Oct'], $this->drawn(Keys::every(3), 6), 'the fitting step does not apply');
    }

    #[Test]
    public function rejectsAStepUnderOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A key step must be 1 or more, 0 given.');

        Keys::every(0);
    }

    #[Test]
    public function drawsTheTextAClosureReturns(): void
    {
        $keys = Keys::using(static fn (string $key, int $index): ?string => 0 === $index % 6 ? strtoupper($key) : null);

        self::assertSame(['JAN', 'JUL'], $this->drawn($keys, 12));
    }

    #[Test]
    public function treatsAnEmptyStringAsNoLabel(): void
    {
        $keys = Keys::using(static fn (string $key): string => 'Jan' === $key ? $key : '');

        self::assertSame(['Jan'], $this->drawn($keys, 1));
        self::assertNull($keys->label('Feb', 1));
    }

    #[Test]
    public function rejectsAClosureThatReturnsAnotherType(): void
    {
        $keys = Keys::using(static fn (string $key): int => 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The keys closure must return a string or null, int returned for "Jan".');

        /* @phpstan-ignore argument.type */
        $keys->label('Jan', 0);
    }

    /**
     * @return list<string>
     */
    private function drawn(Keys $keys, int $autoStep): array
    {
        $drawn = [];
        foreach (self::MONTHS as $index => $month) {
            $label = $keys->label($month, $index, $autoStep);
            if (null !== $label) {
                $drawn[] = $label;
            }
        }

        return $drawn;
    }
}
