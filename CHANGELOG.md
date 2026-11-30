# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `layout` on `Chart::render()` and `Chart::renderDocument()`, as an array or a
  `ChartLayout`, hides the title, the legend, the axes, or the activity key. The plot takes
  the room they free.

### Deprecated

- `StripChartBuilder::withoutLegend()`: render with `layout: ['legend' => false]`.

## 0.7.0 - 2026-09-11

Initial release
