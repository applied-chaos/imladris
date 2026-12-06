<?php

declare(strict_types=1);

namespace App\Filters;

/** How a term's value relates to the field: `v`, `>=v`, `<=v`, `>v`, `<v` or `a..b`. */
enum Comparator
{
    case Eq;
    case Gte;
    case Lte;
    case Gt;
    case Lt;
    case Range;
}
