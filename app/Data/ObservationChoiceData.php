<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Kind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A live Observation offered in a picker. */
#[TypeScript]
final class ObservationChoiceData extends Data
{
    public function __construct(public string $code, public Kind $kind, public string $name) {}
}
