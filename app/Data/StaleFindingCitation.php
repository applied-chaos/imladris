<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the withdrawal used a stale version; `current` is the stored Citation. */
#[TypeScript]
final class StaleFindingCitation extends Data
{
    public function __construct(public string $message, public FindingCitationData $current) {}
}
