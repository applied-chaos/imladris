<?php

declare(strict_types=1);

namespace App\Findings;

use App\Data\FindingData;
use App\Findings\Support\Problem;
use App\Findings\Support\SupportState;

/** The `support` filter of the Findings list. */
enum SupportFilter: string
{
    case All = 'all';
    case Supported = 'supported';
    case Unsupported = 'unsupported';
    case Refuted = 'refuted';
    case Cycle = 'cycle';

    public function matches(FindingData $finding): bool
    {
        return match ($this) {
            self::All => true,
            self::Supported => $finding->state === SupportState::Supported,
            self::Unsupported => ! $finding->supported,
            self::Refuted => $finding->state === SupportState::Refuted,
            self::Cycle => in_array(Problem::Cycle, $finding->problems, true),
        };
    }
}
