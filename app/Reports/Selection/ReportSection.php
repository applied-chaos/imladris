<?php

declare(strict_types=1);

namespace App\Reports\Selection;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportSection: string
{
    case Findings = 'findings';
    case Events = 'events';
    case Indicators = 'indicators';
    case ActionsTaken = 'actions_taken';
    case OutstandingActions = 'outstanding_actions';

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
