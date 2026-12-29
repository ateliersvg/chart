<h1 align="center">
  <img src=".github/atelier-chart.svg" alt="Atelier Chart">
</h1>

<p align="center">Create accessible SVG charts in PHP.</p>

<p align="center">
  <img alt="PHP Version" src="https://img.shields.io/badge/PHP-8.3%2B-48c5ff?labelColor=14141c">
  <img alt="Version" src="https://img.shields.io/packagist/v/atelier/chart?label=Version&labelColor=14141c&color=48c5ff">
  <img alt="Tests" src="https://img.shields.io/github/actions/workflow/status/ateliersvg/chart/CI.yml?branch=main&label=Tests&labelColor=14141c&color=48c5ff">
  <img alt="PHPUnit" src="https://img.shields.io/badge/PHPUnit-12%20%7C%2013-48c5ff?labelColor=14141c">
  <img alt="PHPStan" src="https://img.shields.io/badge/PHPStan-max-48c5ff?labelColor=14141c">
  <img alt="License" src="https://img.shields.io/badge/License-MIT-48c5ff?labelColor=14141c">
</p>

Use the same PHP model for a dashboard widget and a full-page report.<br>
[See all 14 chart types in action](https://ateliersvg.com/chart/charts/), with responsive SVG examples and PHP code.

```php
use Atelier\Chart\Chart;

$model = Chart::bar()
    ->series('Revenue', ['Q1' => 18, 'Q2' => 32, 'Q3' => 24])
    ->build();

echo Chart::render($model);
```

**[Chart types](#chart-types) · [Scales](#scales) · [Themes](#themes) ·
[SVG output](#svg-output) · [Layout](#layout) · [Documentation](#documentation)**

## Installation

```bash
composer require atelier/chart
```

Requires PHP 8.3 or later. Composer installs `atelier/layout` and `atelier/svg`.

## Chart types

<table>
  <tr>
    <td align="center" width="33%">
      <a href="docs/charts/bar.md"><img src="docs/images/bar.svg" width="180" alt="Revenue by quarter for 2025 and 2026"><br>Bar charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/stacked-bar.md"><img src="docs/images/stacked-bar.svg" width="180" alt="Horizontal stacks compare roadmap allocation across Platform, Studio, and Docs"><br>Stacked bar charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/diverging-bar.md"><img src="docs/images/diverging-bar.svg" width="180" alt="Population magnitudes by age group with women to the right and men to the left"><br>Diverging bar charts</a>
    </td>
  </tr>
  <tr>
    <td align="center" width="33%">
      <a href="docs/charts/line.md"><img src="docs/images/line.svg" width="180" alt="Organic and referral signups from Monday to Sunday"><br>Line charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/area.md"><img src="docs/images/area.svg" width="180" alt="Visits over eight days"><br>Area charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/radar.md"><img src="docs/images/radar.svg" width="180" alt="Current product qualities compared with the target profile"><br>Radar charts</a>
    </td>
  </tr>
  <tr>
    <td align="center" width="33%">
      <a href="docs/charts/pie.md"><img src="docs/images/pie.svg" width="180" alt="Revenue share across four sales channels"><br>Pie charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/donut.md"><img src="docs/images/donut.svg" width="180" alt="Traffic share across acquisition sources"><br>Donut charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/scatter.md"><img src="docs/images/scatter.svg" width="180" alt="Customer age compared with annual spend"><br>Scatter plots</a>
    </td>
  </tr>
  <tr>
    <td align="center" width="33%">
      <a href="docs/charts/bubble.md"><img src="docs/images/bubble.svg" width="180" alt="Growth and margin by market, with revenue encoded as bubble area"><br>Bubble charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/gauge.md"><img src="docs/images/gauge.svg" width="180" alt="Current release confidence on a zero to one hundred scale"><br>Gauges</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/sparkline.md"><img src="docs/images/sparkline.svg" width="180" alt="Signups generally rising over seven days"><br>Sparklines</a>
    </td>
  </tr>
  <tr>
    <td align="center" width="33%">
      <a href="docs/charts/activity.md"><img src="docs/images/activity.svg" width="180" alt="Nine weeks of activity shown as a seven-row intensity matrix"><br>Activity charts</a>
    </td>
    <td align="center" width="33%">
      <a href="docs/charts/strip.md"><img src="docs/images/strip.svg" width="180" alt="Production, pause, and production segments occupying one half, one eighth, and three eighths of the strip"><br>Strip charts</a>
    </td>
  </tr>
</table>

## Scales

Pass a PHP array of labels and values to `series()`. Set the same range on each
chart to compare completion rates across teams.

```php
$line = Chart::line()
    ->domain(0, 100)
    ->series('Design', ['Mon' => 42, 'Tue' => 68])
    ->build();

echo Chart::render($line);
```

For scatter and bubble charts, set each axis independently with `xDomain()` and
`yDomain()`. See [Scales](docs/layout/scales.md).

## Themes

Compare three themes on the same [grouped bar chart](docs/getting-started.md#render-a-chart).

<table>
  <tr>
    <td align="center" width="33%">
      <img src="docs/images/theme-default.svg" width="220" alt="Blue and violet bars on a black background"><br>
      <code>Theme::default()</code>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/theme-warm.svg" width="220" alt="Terracotta and teal bars on a cream background"><br>
      <code>Theme::warm()</code>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/theme-mono.svg" width="220" alt="Grouped bars in two shades of gray on white"><br>
      <code>Theme::mono()</code>
    </td>
  </tr>
</table>

```php
use Atelier\Chart\Theme\Theme;

echo Chart::render($model, Theme::warm());
```

### Palettes

Start with a preset and override the colors you need.
Series use the palette in order.

```php
$report = Theme::warm()
    ->with(
        backgroundColor: '#ffffff',
        gridColor: '#e2e8f0',
        palette: ['#475569', '#0f766e'],
    );

echo Chart::render($model, $report);
```

### Series colors

An explicit color on a series takes priority over its palette entry. Use it
to keep a series recognizable when its position changes.

```php
$trend = Chart::line()
    ->series('Revenue', ['Jan' => 18, 'Feb' => 27, 'Mar' => 24], '#0f766e')
    ->build();

echo Chart::render($trend, $report);
```

See [all five presets](docs/themes/presets.md), including `Theme::alto()` and
`Theme::dark()`, and [custom themes](docs/themes/custom-themes.md) for fonts, axes and labels.

## SVG output

`Chart::renderDocument($model)` returns an Atelier SVG document for further composition.
Each SVG includes `role="img"`, a title and a text summary of the plotted values.
Use `description()` to add context. See [Getting started](docs/getting-started.md#render-a-chart).

To target chart elements from CSS or JavaScript, enable classes and data attributes.

```php
use Atelier\Chart\Renderer\Svg\SvgRenderOptions;

echo Chart::render($model, options: new SvgRenderOptions(
    classes: true,
    dataAttributes: true,
));
```

The same options apply to `Chart::renderDocument()` and `SvgRenderer`.

### Layout

Use `layout` to position the title and legend, hide the axes or adjust padding.
Chart skips crowded labels automatically. Set `keys` to `3` to show every third category.

```php
echo Chart::render($model, layout: [
    'title' => 'bottom',
    'legend' => false,
    'keys' => 3,
    'padding' => 8,
]);
```

You can also change the canvas size, hide value labels or
[draw horizontal bars](docs/charts/bar.md#horizontal-bars) without rebuilding the model.

```php
echo Chart::render($model, layout: [
    'size' => [480, 320],
    'values' => false,
    'orientation' => 'horizontal',
]);
```

To reuse a theme, layout, SVG attributes and value formatter across charts,
pass a [`ChartOptions` object](src/ChartOptions.php) as the second argument to
`Chart::render()` or `Chart::renderDocument()`.

## Documentation

- [Build and save a chart](docs/getting-started.md)
- [Compare all 14 chart types](https://ateliersvg.com/chart/charts/)
- [Organize data series](docs/series/overview.md)
- [Place axes, labels and legends](docs/layout/overview.md)
- [Set the scales](docs/layout/scales.md)
- [Format values](docs/layout/labels.md)
- [Customize a theme](docs/themes/overview.md)

[Full documentation](https://ateliersvg.com/chart/)

## Contributing

[Report a bug or suggest a feature](https://github.com/ateliersvg/chart/issues/new)
or [open a pull request](https://github.com/ateliersvg/chart/pulls).

Run the checks before submitting a change.

```bash
composer qa
```

Please add tests for your changes and update the documentation where needed.

## License

Atelier Chart is released under the [MIT License](LICENSE).
