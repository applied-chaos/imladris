<?php

declare(strict_types=1);

namespace App\Data;

use App\Citations\Stance;
use App\Records\ReviewState;
use App\Review\ReviewKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One live claim that cites an item of Evidence. */
#[TypeScript]
final class EvidenceCitationData extends Data
{
    public function __construct(public string $code, public ReviewKind $kind, public Stance $stance, public ReviewState $review_state, public string $locator = '', public string $summary = '') {}
}
