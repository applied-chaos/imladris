<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Incident a Briefing is about. */
#[TypeScript]
final class BriefingIncidentData extends Data
{
    public function __construct(public string $id, public string $reference, public string $title, public ?string $summary) {}
}
