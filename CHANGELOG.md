# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `ChartOptions`, every rendering setting in one value: `theme`, `layout`, `attributes`
  and `formatter`. `Chart::render()` and `Chart::renderDocument()` take it second, as an
  object or an array with the same keys. A lone `Theme` second, and the named arguments
  `theme`, `formatter` and `options`, keep working.
- `ChartLayout`, the `layout` option, hides the title, the legend, or the axes, and the plot
  takes the room they free. It also places the title (`top`, `bottom`) and the legend
  (`auto`, `top`, `bottom`, `right`), picks the category labels drawn (`keys`: `auto`,
  `all`, a step, or a closure, through `Keys`), and sets the `padding` around the chart as
  `Insets` or a CSS-like list of 1 to 4 numbers; the array form also takes these objects.
  What a chart draws past its plot (label descents, points, pie rows) lives in the padding,
  raised to hold it; a padding equal to a family's edges renders as none. Hiding the legend
  of an activity calendar hides its intensity key. An option a family has no part for is
  ignored.
- `ChartLayout` options `values`, `size` and `orientation` override the model's
  `showValues()`, `size()` and `horizontal()`/`vertical()` when the chart renders; unset,
  they keep the model's value, and a value equal to it renders as unset. `values` applies to
  bar, line, area, stacked and diverging charts, with the stacked size thresholds kept.
  `size` takes `[width, height]` or a `Size`, for every family, and throws the message of a
  builder size under the family minimum. `orientation` takes `'horizontal'`, `'vertical'`
  or a `BarOrientation`: stacked and diverging charts take either direction, and a bar
  chart renders horizontal grouped bars, categories on the left, the value scale at the
  bottom, each value label at the end of its bar or inside it when the plot ends first.
  Line, area and the other families ignore `orientation`; radar ignores `values`.
- `SvgDocumentFactory::create()` takes an optional `Size` that replaces the size of the
  chart on the document.

### Changed

- Category labels that would overlap are thinned to every n-th one from the first, with n
  the smallest step that keeps them apart, on bar, line, area, stacked, and diverging
  charts in both orientations. Twenty-four `Jan 2025` labels on a 720 px line chart drew
  over each other; 8 are drawn. Labels that fit render as before.
- Activity cells grow into the room the chart gives them, past the former 20 px limit. The
  grid is centered, the key sits under it, and period labels skip columns so they never
  overlap. A label that would pass the right edge is left out.
- Gauge arcs thicken with their radius, past the former 16 px and 22 px limits. A thick
  arc takes its room from the radius and stays clear of the title, legend, and bounds.
- One band layout for every chart family: the title, legend rows, scales, and edge padding
  of radar, gauge, pie, strip, and activity charts come from the constants bar and line
  charts use. Their titles sit at the 26 px edge on the 34 px baseline.
- Pie, donut, radar, gauge, and activity calendar marks take the largest size that fits
  their plot and are centered in it. The former width caps of the wide pie disc (20.5% of
  the width) and of the gauge (32%) are gone.
- Gauge bounds hidden with the axes give their row back to the arc.
- A gauge gets its own frame: a 9 px gap under the title or legend, as nothing overhangs
  the round top of its arc, and a 13 px edge under its bounds. A gauge too small to keep
  its value label inside its innermost arc throws `InvalidArgumentException` instead of
  drawing an arc over the label or with a negative radius.
- The legend column of a wide pie chart is measured against the canvas bands, and a narrow
  disc with its legend under it may shrink to a 30 px radius: every pie that 0.7.0 drew
  still renders.

### Deprecated

- `StripChartBuilder::withoutLegend()`: render with `layout: ['legend' => false]`.
- `PlotLayout`: renamed `FrameBuilder` and marked internal. The old name keeps its
  methods and delegates to `FrameBuilder`.

### Fixed

- Allow Layout 0.8 alongside 0.7 so Chart can be installed with Diagram 0.8.
- Legends of vertical stacked and diverging bar charts measured on their own plot. A
  series name that fits is no longer rejected as too wide.
- Radar title and legend kept in place when the axes are hidden, instead of moving 36 px
  left.
- Strips and activity strip cells, which stop at 56 px thick, centered in their plot. A
  hidden title or legend no longer leaves a blank band under the strip, and activity strip
  cells take the room above their bounds instead of leaving 66 px blank under them.
- Gauges bounded by their width centered in their plot instead of resting on the bottom
  edge, so a hidden title or legend grows the arc.
- Pie disc without its legend placed under the title like the disc with a legend.
- Horizontal stacked and diverging bars without axes keep the 26 px edge padding under the
  plot instead of 30 px.

## 0.7.0 - 2026-09-11

Initial release
