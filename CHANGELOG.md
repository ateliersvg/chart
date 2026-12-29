# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## 0.8.0 - 2026-12-29

### Added

- `ChartOptions`, shared settings for themes, layout, SVG attributes and formatting
- `ChartLayout` options for title and legend placement, axis visibility and padding
- `keys`, a category label interval or callback for selecting visible labels
- `size`, a canvas size override for any chart at render time
- `values` to toggle labels on bar, line, area, stacked and diverging charts
- `orientation`, a direction override for grouped, stacked and diverging bars
- `SvgDocumentFactory::create()` support for an optional `Size`

### Changed

- Chart supports `atelier/layout` 0.7 and 0.8
- Bar, line, area, stacked and diverging charts skip overlapping category labels
- Pie, donut, radar, gauge and activity charts center the plot in the available space
- Activity calendars scale cells to fit the grid and skip overlapping period labels
- Gauge arcs scale with their radius
- Gauges throw `InvalidArgumentException` when the value label cannot fit
- `StripChartBuilder::withoutLegend()` is deprecated in favor of the `legend` layout option
- `PlotLayout` is deprecated

### Fixed

- Legend width calculation on vertical stacked and diverging bars
- Extra padding under horizontal stacked and diverging bars with hidden axes
- Radar titles and legends shifting left when axes were hidden
- Extra space around strips, activity charts and gauges with hidden elements
- Misaligned pie charts with hidden legends
- Pie chart sizing on narrow canvases and with wide legends

## 0.7.0 - 2026-09-11

Initial release
