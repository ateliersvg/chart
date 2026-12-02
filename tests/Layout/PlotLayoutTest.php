<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Layout;

use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\FrameBuilder;
use Atelier\Chart\Layout\PlotFrame;
use Atelier\Chart\Layout\PlotLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlotLayout::class)]
#[UsesClass(FrameBuilder::class)]
#[UsesClass(ChartLayout::class)]
#[UsesClass(PlotFrame::class)]
final class PlotLayoutTest extends TestCase
{
    #[Test]
    public function keepsTheFormerNameWorking(): void
    {
        $layout = new PlotLayout();
        $builder = new FrameBuilder();
        $bare = new ChartLayout(title: false, axes: false);

        self::assertSame(FrameBuilder::TITLE_BAND, PlotLayout::TITLE_BAND);
        self::assertSame(FrameBuilder::titleOffset($bare), PlotLayout::titleOffset($bare));
        self::assertSame($builder->cartesianWidth(720.0, $bare), $layout->cartesianWidth(720.0, $bare));
        self::assertSame($builder->horizontalBarWidth(720.0), $layout->horizontalBarWidth(720.0));
        self::assertEquals($builder->cartesian(720.0, 420.0, 1, $bare, true), $layout->cartesian(720.0, 420.0, 1, $bare, true));
        self::assertEquals($builder->horizontalBar(720.0, 420.0, 2, $bare), $layout->horizontalBar(720.0, 420.0, 2, $bare));
    }
}
