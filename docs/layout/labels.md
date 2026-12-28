---
title: Labels
description: Place accessible descriptions and supported value labels without relying on hover.
order: 40
---

# Labels

Atelier Chart keeps essential information in the SVG. Titles, descriptions, axis
labels, and value labels do not require JavaScript or hover.

<figure class="product-output product-output--chart">
<img src="../images/bar.svg" alt="Grouped bar chart with visible values above each bar">
<figcaption>Bar charts show value labels above the bars by default.</figcaption>
</figure>

## Accessible context

Every chart has a title. Add a description when the title alone does not communicate
the subject, units, comparison, or time period.

```php
$model = Chart::bar()
    ->title('Quarterly revenue')
    ->description('Revenue by quarter for 2025 and 2026, in millions.')
    ->series('2025', ['Q1' => 18, 'Q2' => 32])
    ->series('2026', ['Q1' => 26, 'Q2' => 24])
    ->build();
```

The root SVG has `role="img"` and an `aria-label` containing the chart title. Its `<title>`
and `<desc>` preserve the title, optional description, and generated data summary.

## Value labels

Grouped bars show values by default. Line, area, radar, stacked bar, and diverging bar
charts hide them by default. Use `showValues()` or `showValues(false)` to change the
supported chart's setting, or the `values` option of the [layout](overview.md#layout) to
set it at render time for bar, line, area, stacked bar, and diverging bar charts. A radar
keeps the setting of its model.

```php
$model = Chart::stackedBar()
    ->showValues()
    ->series('Product', ['Jan' => 42, 'Feb' => 36])
    ->series('Services', ['Jan' => 24, 'Feb' => 31])
    ->build();
```

Stacked bars omit a value label when its segment is too small to contain the text, with
either setting. Horizontal grouped bars place a label inside the end of its bar when the
plot ends before the label would. Pie
and donut legends always show calculated percentages. Gauges show the primary value,
range bounds, unit, and comparison values. Sparklines show first and last values when
their height is at least 48 pixels.

## Category labels

The category labels under a bar, line, area, stacked, or diverging chart, beside the rows
of a horizontal bar chart, and over the columns of an activity calendar follow the `keys`
option of the [layout](overview.md#layout).

| Value | Object form | Labels drawn |
|---|---|---|
| `'auto'` | `Keys::auto()` | every label when they fit; otherwise every n-th one from the first, with n the smallest step that keeps them apart |
| `'all'` | `Keys::all()` | every label, even when they overlap |
| `3` | `Keys::every(3)` | the labels at index 0, 3, 6, and so on |
| a closure | `Keys::using($closure)` | the text the closure returns for each category and its index; `null` or `''` draws nothing |

```php
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\Keys;

// "Jan 2026" becomes "2026"; the other months draw no label.
echo Chart::render($model, layout: new ChartLayout(keys: Keys::using(
    static fn (string $key, int $index): ?string => str_starts_with($key, 'Jan') ? substr($key, 4) : null,
)));
```

`'auto'` gives each label the estimated width of the longest one, 5.6 pixels a character
plus an 8 pixel gap, and compares it with the band of one category. Twenty-four monthly
labels such as `Jan 2026` on a 720 pixel line chart draw every third one. Beside the rows
of a horizontal bar chart, a label takes 14 pixels of height. On an activity calendar,
`'auto'` keeps its own step: at most six period labels across, spaced wider for long ones.
A step or a closure applies there to the columns, and a label that would pass the right
edge is still left out.

A label left out stays in the data summary of the SVG description and in the
`data-category` attribute of its marks. Radar, pie, donut, gauge, strip, activity strip,
scatter, bubble, and sparkline charts ignore `keys`: their labels name every spoke or
slice, or their axes are numeric.

## Alignment

The renderer aligns tick, category, value, and radial labels from their geometry. This
includes selecting left, center, or right text anchors around a radar chart. Individual
alignment and offsets are not configurable.

## Data attributes

Enable machine-readable values when you need to inspect marks or add interactions:

```php
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;

$svg = Chart::render($model, options: new SvgRenderOptions(dataAttributes: true));
```

With this option:

- Cartesian marks expose series, category, and value.
- Scatter and bubble points expose series, x, y, and size (1 for scatter points).
- Pie and donut slices expose label, value, and ratio.
- Activity cells expose series, category, value, and optional labels.
- Strip segments expose label, weight, and ratio.

Numeric attributes and the accessible summary preserve model floats independently of the
visible formatter and PHP's `serialize_precision` setting. They cannot recover precision
lost when input was converted to floats.

These attributes can support progressive enhancement, but accessible interpretation
should still come from the chart title, description, and visible labels.
