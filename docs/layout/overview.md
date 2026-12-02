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

The same model, size, and theme always produce the same SVG.

## Configurable behavior

The builders expose the decisions that belong to the chart semantics:

- `title()` and `description()` provide the accessible chart context.
- `size()` sets the coordinate space used for layout.
- `showValues()` controls value labels on supported chart types.
- `horizontal()` and `vertical()` set bar orientation where supported.
- `axes()` names the numeric axes on scatter and bubble charts.
- Explicit colors and themes set visual roles.

## Parts to draw

The renderer draws every part of a chart by default. Set `layout` in the chart options, or
pass it by name to `Chart::render()` or `Chart::renderDocument()`, to leave some out, as an
array or a `ChartLayout`:

```php
use Atelier\Chart\Layout\ChartLayout;

echo Chart::render($model, ['layout' => ['title' => false, 'axes' => false]]);
echo Chart::render($model, layout: new ChartLayout(legend: false));
```

| Part | Hides |
|------|-------|
| `title` | the visible title; the SVG keeps it as its accessible name |
| `legend` | the series, slice, segment, and gauge comparison legends |
| `axes` | tick labels, grid lines, axis names, radar levels, and gauge bounds |
| `key` | the intensity key of an activity chart |

Category labels and the zero baseline stay: they identify the marks. Every chart family
cuts its canvas into the same bands: the title, one band per legend row, the scales, and
an edge padding. A hidden part takes its band with it, and the plot grows into the room.
Bars, lines, and areas stretch to fill the plot. Pie, donut, radar, gauge, and activity
calendar marks keep their shape: they take the largest size that fits the plot and are
centered in it. A strip and the cells of an activity strip stop at 56 pixels thick and are
centered in the room left.

Hidden axes free the scale margins of bar, line, area, scatter, bubble, stacked, and
diverging charts, and the room of the bounds under a gauge. Radar levels sit inside the
radar and free no room. An activity strip draws no key and no axes, so those two parts
leave it unchanged. An unknown part or a value that is not a boolean throws a package
`InvalidArgumentException`.

## Automatic behavior

Plot margins, tick intervals, zero baselines, mark positions, label alignment, and
legend placement are computed automatically from the model, its size, and the parts to
draw. These internal layout decisions do not have public setters.

Continue with [Scales](scales.md), [Legends](legends.md), [Labels](labels.md), and
[Sizing](sizing.md) for the behavior of each part.
