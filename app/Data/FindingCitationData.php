<?php

declare(strict_types=1);

namespace App\Data;

use App\Citations\Stance;
use App\Findings\Support\NodeKind;
use App\Models\PrincipalKind;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One thing a Finding cites: Evidence, a Relationship or another Finding. */
#[TypeScript]
final class FindingCitationData extends Data
{
    /**
     * @param  string  $note  what the target itself rests on, such as "cites EV-014"
     * @param  bool  $restricted  Restricted Evidence the reader is not named on: label, locator and excerpt are blank
     * @param  ReviewState  $review_state  of the cited claim; Evidence is always accepted
     * @param  string  $author  Author of the cited claim; who cited it, for Evidence
     */
    public function __construct(
        public string $id,
        public string $target,
        public NodeKind $kind,
        public Stance $stance,
        public string $label,
        public string $note,
        public string $locator,
        public string $excerpt,
        public ?string $sha256,
        public bool $restricted,
        public string $cited_by,
        public string $cited_at,
        public ReviewState $review_state,
        public string $author,
        public PrincipalKind $author_kind,
        public int $version,
    ) {}
}
