<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Timeline in brief: its first and last accepted Events, status changes left out. */
#[TypeScript]
final class OverviewStoryData extends Data
{
    public function __construct(
        public ?OverviewEventData $first,
        public ?OverviewEventData $last,
        public int $events,
    ) {}
}
