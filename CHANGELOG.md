# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `layout` on `Chart::render()` and `Chart::renderDocument()`, as an array or a
  `ChartLayout`, hides the title, the legend, the axes, or the activity key. The plot takes
  the room they free.

### Changed

- Activity cells grow into the room the chart gives them, past the former 20 px limit. The
  grid is centered, the key sits under it, and period labels skip columns so they never
  overlap. A label that would pass the right edge is left out.
- Gauge arcs thicken with their radius, past the former 16 px and 22 px limits. A thick
  arc takes its room from the radius and stays clear of the title, legend, and bounds.

### Deprecated

- `StripChartBuilder::withoutLegend()`: render with `layout: ['legend' => false]`.

### Fixed

- Legends of vertical stacked and diverging bar charts measured on their own plot. A
  series name that fits is no longer rejected as too wide.

## 0.7.0 - 2026-09-11

Initial release
