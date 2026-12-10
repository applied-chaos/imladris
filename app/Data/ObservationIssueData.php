<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A warning about an accepted Observation: `pointer` is where in the item, `message` says what (an OCSF class deprecation, say). */
#[TypeScript]
final class ObservationIssueData extends Data
{
    public function __construct(public string $pointer, public string $message) {}
}
