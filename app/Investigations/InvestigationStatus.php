<?php

declare(strict_types=1);

namespace App\Investigations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an Investigation stands. The moves between statuses are the table in `next()`, the only place that says what may follow what. */
#[TypeScript]
enum InvestigationStatus: string
{
    case Open = 'open';
    case Paused = 'paused';
    case Concluded = 'concluded';

    /**
     * The statuses an Investigation in this status may move to. Staying in the same status (revising other fields) is always allowed.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Open => [self::Paused, self::Concluded],
            self::Paused => [self::Open, self::Concluded],
            self::Concluded => [self::Open],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return $this === $to || in_array($to, $this->next(), true);
    }
}
