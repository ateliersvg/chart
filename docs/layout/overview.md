---
title: Scales and layout
description: Understand how chart values become positioned, labelled, accessible SVG geometry.
order: 10
---

# Scales and layout

Scales map validated values into coordinates. Layout allocates space for the title,
legend, plot, axes, and labels before the renderer constructs the SVG document.

<figure class="product-output product-output--chart">
<img src="../images/bar.svg" alt="Grouped bars with title, legend, axes, labels, and plot marks">
<figcaption>The renderer places every visual element from the model, dimensions, and theme.</figcaption>
</figure>

## Render SVG

Build a model, then pass it directly to `Chart::render()`.

```php
use Atelier\Chart\Chart;

$model = Chart::bar()
    ->title('Quarterly revenue')
    ->description('Revenue by quarter for 2025 and 2026, in millions.')
    ->series('2025', ['Q1' => 18, 'Q2' => 32, 'Q3' => 24, 'Q4' => 42])
    ->series('2026', ['Q1' => 26, 'Q2' => 24, 'Q3' => 38, 'Q4' => 35])
    ->build();

echo Chart::render($model);
```

Use `toSvgDocument()` when the result must remain an Atelier SVG document for further
composition.

```php
$document = Chart::renderDocument($model);
```

## Layout stages

1. The builder validates input and creates an immutable chart model.
2. Layout allocates the title, legend, plot, axes, and labels within the canvas.
3. Scales map data domains to positions and generate readable ticks.
4. The theme resolves background, text, grid, axis, and series colors.
5. The SVG renderer creates the document and semantic attributes.

The same model, layout and theme produce the same SVG.

## Configurable behavior

The builders expose the decisions that belong to the chart semantics:

- `title()` and `description()` provide the accessible chart context.
- `size()` sets the coordinate space used for layout.
- `showValues()` controls value labels on supported chart types.
- `horizontal()` and `vertical()` set bar orientation where supported.
- `axes()` names the numeric axes on scatter and bubble charts.
- Explicit colors and themes set visual roles.

## Layout

Use `size`, `values` and `orientation` to override the canvas size, value labels and bar direction at render time.

The layout arranges a chart on its canvas: the parts drawn, where the title and legend sit,
which category labels show, and the room kept at the edges. The same model renders for a
dashboard, a report, or a phone without being rebuilt. Set `layout` in the chart options,
or pass it by name to `Chart::render()` or `Chart::renderDocument()`, as an array or a
`ChartLayout`:

```php
use Atelier\Chart\Layout\ChartLayout;
use Atelier\Chart\Layout\Keys;
use Atelier\Chart\Layout\LegendPosition;
use Atelier\Chart\Model\BarOrientation;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Size;

echo Chart::render($model, ['layout' => ['title' => false, 'axes' => false]]);
echo Chart::render($model, layout: ['legend' => 'bottom', 'keys' => 3, 'padding' => [8, 16]]);
echo Chart::render($model, layout: ['size' => [360, 280], 'values' => false, 'orientation' => 'horizontal']);
echo Chart::render($model, layout: new ChartLayout(
    legend: LegendPosition::Bottom,
    keys: Keys::every(3),
    padding: new Insets(8, 16, 8, 16),
    size: new Size(360, 280),
    orientation: BarOrientation::Horizontal,
));
```

| Option | Array form | Default | Effect |
|---|---|---|---|
| `title` | `true`, `false`, `'top'`, `'bottom'` | `'top'` | the visible title, above or under everything else; `false` hides it and the SVG keeps it as its accessible name |
| `legend` | `true`, `false`, `'auto'`, `'top'`, `'bottom'`, `'right'` | `'auto'` | the series, slice, segment, and gauge comparison legends, and the intensity scale of an activity calendar; see [Legends](legends.md#position) |
| `axes` | `true`, `false` | `true` | tick labels, grid lines, axis names, radar levels, and gauge bounds |
| `keys` | `'auto'`, `'all'`, a step, a closure | `'auto'` | the category labels drawn; see [Labels](labels.md#category-labels) |
| `padding` | a number, or a list of 1 to 4 numbers | none | the room between the canvas edge and the chart |
| `values` | `true`, `false` | the model's | the value labels of bar, line, area, stacked, and diverging charts; see [Labels](labels.md#value-labels) |
| `size` | `[width, height]` | the model's | the canvas, for every family; see [Sizing](sizing.md#size-at-render-time) |
| `orientation` | `'horizontal'`, `'vertical'` | the model's | the direction of bar, stacked, and diverging charts |

`true` stands for `'top'` and `'auto'`. In the object form, `title` takes a `TitlePosition`,
`legend` a `LegendPosition`, `keys` a `Keys`, `padding` an `Insets` and `size` a `Size` of
atelier/layout, and `orientation` a `BarOrientation`; `false` reads back as `null`. The
array form takes these objects too: `['keys' => Keys::every(3), 'padding' => Insets::all(8)]`.

`values`, `size`, and `orientation` left unset keep what the model says: its `showValues()`,
its `size()`, its `horizontal()` or `vertical()`. Set, they override it when the chart
renders, and a value equal to the model's renders exactly as none. `orientation` turns a
bar chart horizontal: categories on the left, the bars of each category one under the
other, the value scale along the bottom. It sets either direction of stacked and diverging
charts. Line and area charts, and the families without bars, ignore it.

Category labels and the zero baseline stay: they identify the marks. Every chart family
cuts its canvas into the same bands: the title, one band per legend row, the scales, and
an edge padding. A hidden part takes its band with it, and the plot grows into the room.
Bars, lines, and areas stretch to fill the plot. Pie, donut, radar, gauge, and activity
calendar marks keep their shape: they take the largest size that fits the plot and are
centered in it. A strip and the cells of an activity strip stop at 56 pixels thick and are
centered in the room left.

Hidden axes free the scale margins of bar, line, area, scatter, bubble, stacked, and
diverging charts, and the room of the bounds under a gauge. Radar levels sit inside the
radar and free no room. An activity strip draws no legend and no axes, so those two parts
leave it unchanged.

A title at the bottom takes the same band under everything else, and a legend at the
bottom takes its band above it: the plot, its category or value row, the legend, then the
title. The top padding then sits above the legend or the plot.

Without `padding`, each family keeps its edges: 12 pixels above the title, 26 on the other
sides, and 13 under a gauge. A padding replaces them on all four sides, in the CSS order:
one value for every side; vertical and horizontal; top, horizontal, and bottom; or top,
right, bottom, and left. The value column, category row, and day column of the scales sit
inside it.

A chart draws a little past its plot and scale rows: the descent of the labels under a
row, the axis name under a scatter scale, the bottom radar labels, a point on a bound of
the domain, the percentages of pie rows, and the period labels of an activity calendar.
That overhang lives in the padding. A padding smaller than it is raised to it, so with a
padding of 0 the lowest text ends on the canvas edge instead of crossing it. A padding equal
to a family's edges renders exactly as no padding. A band under the plot keeps the overhang
between the band and the scale row.

The overhang is fixed, not measured from the text. A tick label wider than the 36 pixel
value column, a category label wider than the 82 pixel column of a horizontal bar chart,
the last tick label centered on the right edge of the plot, a category label wider than its
band, or a radar side label longer than its 48 pixel allowance can cross a small padding,
as they cross the family edges today. A full bubble on a side of the domain can cross it by
2 pixels. A padding too large for the chart throws an `InvalidArgumentException` that names
it.

One layout serves charts of every family. An option a family has no part for is ignored:
`keys` on a pie, `'right'` on a bar chart, `values` on a radar or a pie, `orientation` on a
line chart. An unknown option, a value of the wrong type, an unknown position, an empty or
negative padding or one of more than 4 values, a step under 1, a size that is not two
positive numbers, or an unknown orientation throws a package `InvalidArgumentException`
naming the option.

## Automatic behavior

Tick intervals, zero baselines, mark positions, and label alignment are computed from the
model, its size, and the layout. The edges, band order, legend place, category labels,
value labels, size, and bar direction follow the layout options above; the rest has no
public setter.

Continue with [Scales](scales.md), [Legends](legends.md), [Labels](labels.md), and
[Sizing](sizing.md) for the behavior of each part.
