<?php

declare(strict_types=1);

namespace App\Reports\Selection;

use App\Filters\FilterList;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportSection: string
{
    case Findings = 'findings';
    case Events = 'events';
    case Indicators = 'indicators';
    case ActionsTaken = 'actions_taken';
    case OutstandingActions = 'outstanding_actions';

    public function filterList(): FilterList
    {
        return match ($this) {
            self::Findings => FilterList::Findings,
            self::Events => FilterList::Timeline,
            self::Indicators => FilterList::Indicators,
            self::ActionsTaken, self::OutstandingActions => FilterList::Actions,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Findings => 'Findings',
            self::Events => 'Events',
            self::Indicators => 'Indicators',
            self::ActionsTaken => 'Actions taken',
            self::OutstandingActions => 'Outstanding actions',
        };
    }
}
