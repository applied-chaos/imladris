<?php

declare(strict_types=1);

namespace App\Actions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an Action stands. The moves between statuses are the table in `next()`, the only place that says what may follow what. */
#[TypeScript]
enum ActionStatus: string
{
    case Planned = 'planned';
    case Attempted = 'attempted';
    case Completed = 'completed';
    case Verified = 'verified';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * The statuses an Action in this status may move to. Staying in the same status (revising other fields) is always allowed.
     * `Verified` additionally needs a supporting Observation, checked by `Actions`.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Planned => [self::Attempted, self::Completed, self::Failed, self::Cancelled],
            self::Attempted => [self::Completed, self::Failed, self::Cancelled],
            self::Completed => [self::Verified, self::Failed],
            self::Verified => [self::Failed],
            self::Failed => [self::Planned, self::Attempted],
            self::Cancelled => [self::Planned],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return $this === $to || in_array($to, $this->next(), true);
    }
}
