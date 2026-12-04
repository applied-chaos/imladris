<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One row of the Incident list: the Incident, its Lead's username and the proposed claims awaiting a decision. */
#[TypeScript]
final class IncidentRowData extends Data
{
    public function __construct(public IncidentData $incident, public ?string $lead, public int $to_review) {}
}
