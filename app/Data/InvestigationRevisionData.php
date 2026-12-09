<?php

declare(strict_types=1);

namespace App\Data;

use App\Investigations\InvestigationStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Revision of an Investigation: the full content at that point (scope Entities by reference), who recorded it, in which Agent Run, and why. */
#[TypeScript]
final class InvestigationRevisionData extends Data
{
    /** @param list<string> $entities */
    public function __construct(
        public string $id,
        public int $number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public string $question,
        public InvestigationStatus $status,
        public array $entities,
        public ?string $window_from,
        public ?string $window_until,
        public ?string $conclusion,
    ) {}
}
