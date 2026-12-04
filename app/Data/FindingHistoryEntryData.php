<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One audit entry about a Finding or its Citations, worded for the History tab. */
#[TypeScript]
final class FindingHistoryEntryData extends Data
{
    public function __construct(public int $sequence, public string $occurred_at, public string $author, public string $summary) {}
}
