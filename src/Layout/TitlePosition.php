<?php

declare(strict_types=1);

namespace Atelier\Chart\Layout;

/**
 * Where the visible title sits: in its band above everything else, or under everything else.
 */
enum TitlePosition: string
{
    case Top = 'top';
    case Bottom = 'bottom';
}
