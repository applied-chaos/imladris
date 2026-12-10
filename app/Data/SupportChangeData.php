<?php

declare(strict_types=1);

namespace App\Data;

use App\Reviews\SupportChangeKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Retraction, Clock-skew Correction or refutation behind an Assertion (`via` names the supporting Assertion it was reached through, null when cited directly); `after_review` is true when it came after the latest Review, which makes the Assertion stale. */
#[TypeScript]
final class SupportChangeData extends Data
{
    public function __construct(
        public SupportChangeKind $kind,
        public string $at,
        public string $reference,
        public ?string $via,
        public string $detail,
        public bool $after_review,
    ) {}
}
