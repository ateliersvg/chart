<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

/**
 * Where the legend sits.
 *
 * - `Auto`: the place each family gives it: a band under the title, a column beside a wide
 *   pie, rows under a narrow pie or a strip, the intensity scale under an activity grid.
 * - `Top`, `Bottom`: above or under the plot.
 * - `Right`: the pie column, whatever the width. Other families use `Auto`.
 */
enum LegendPosition: string
{
    case Auto = 'auto';
    case Top = 'top';
    case Bottom = 'bottom';
    case Right = 'right';
}
