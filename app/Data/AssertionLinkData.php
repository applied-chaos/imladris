<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AssertionType;
use App\Assertions\LinkRelation;
use App\Assertions\LinkTargetKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A support or contradiction link as made. For an Assertion target it names one Revision (`revision_number`), and
 * `target_is_current` is false once that Assertion has moved on, so a reader sees the support was given against an older
 * Revision. `summary` is the Observation's summary or the Assertion's statement; it is null with `content_withheld` when the
 * caller may not read the Observation.
 */
#[TypeScript]
final class AssertionLinkData extends Data
{
    public function __construct(
        public LinkRelation $relation,
        public LinkTargetKind $kind,
        public string $target_id,
        public string $target_reference,
        public ?string $revision_id,
        public ?int $revision_number,
        public ?bool $target_is_current,
        public ?AssertionType $target_type,
        public ?string $summary,
        public bool $content_withheld,
    ) {}
}
