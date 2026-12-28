<?php

declare(strict_types=1);

namespace Atelier\Chart\Tests\Renderer\Svg;

use Atelier\Chart\Accessibility\DataSummary;
use Atelier\Chart\Chart;
use Atelier\Chart\Model\CartesianChart;
use Atelier\Chart\Renderer\Svg\SvgDocumentFactory;
use Atelier\Chart\Theme\Theme;
use Atelier\Layout\Geometry\Size;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SvgDocumentFactory::class)]
#[UsesClass(DataSummary::class)]
#[UsesClass(CartesianChart::class)]
final class SvgDocumentFactoryTest extends TestCase
{
    #[Test]
    public function createsAnAccessibleIdFreeDocument(): void
    {
        $chart = Chart::bar()->description('Quarterly values.')->series('A', ['Q1' => 1])->build();
        $root = (new SvgDocumentFactory())->create($chart, Theme::default())->getSvg();

        self::assertSame('img', $root->getAttribute('role'));
        self::assertSame('Bar chart', $root->getAttribute('aria-label'));
        self::assertNull($root->getAttribute('id'));
    }

    #[Test]
    public function opensTheDocumentAtAGivenSize(): void
    {
        $chart = Chart::bar()->series('A', ['Q1' => 1])->build();
        $factory = new SvgDocumentFactory();
        $root = $factory->create($chart, Theme::default(), size: new Size(360.5, 280.0))->getSvg();

        self::assertSame('360.5', (string) $root->getAttribute('width'));
        self::assertSame('280', (string) $root->getAttribute('height'));
        self::assertSame('0 0 360.5 280', $root->getAttribute('viewBox'));
        self::assertSame('720', (string) $factory->create($chart, Theme::default())->getSvg()->getAttribute('width'));
    }
}
