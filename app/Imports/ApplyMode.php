<?php

declare(strict_types=1);

namespace App\Imports;

enum ApplyMode
{
    /** One pass without savepoints; the first refused record aborts it. */
    case Fast;

    /** A savepoint per record, so every refused record is reported. */
    case Collect;
}
