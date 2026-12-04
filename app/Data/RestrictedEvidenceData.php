<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\Evidence;
use App\OpenApi\StringList;
use App\Records\Marking;
use App\Records\Markings;
use App\Records\Pap;
use App\Records\Tlp;
use Illuminate\Database\Eloquent\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Restricted item as a member who is not named sees it: that it exists, and its hash. */
#[TypeScript]
final class RestrictedEvidenceData extends Data
{
    /**
     * @param  list<string>  $superseded_by
     * @param  list<string>  $redacted_copies
     * @param  list<string>  $leads  Leads of the Incident, who can grant access
     * @param  list<string>  $named_members  filled in only for a Lead, who manages access
     */
    public function __construct(
        #[LiteralTypeScriptType('\'restricted\'')]
        public string $view,
        public string $code,
        public string $sha256,
        public int $size_bytes,
        public string $collected_at,
        public string $collected_by,
        public ?string $supersedes,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $superseded_by,
        public ?string $redacted_from,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $redacted_copies,
        public int $custody_entries,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $leads,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $named_members,
        public Tlp $tlp,
        public Pap $pap,
    ) {}

    /**
     * @param  list<string>  $leads
     * @param  list<string>  $namedMembers
     */
    public static function fromEvidence(Evidence $evidence, array $leads, array $namedMembers, ?Marking $marking = null): self
    {
        $marking ??= Markings::of([$evidence])[$evidence->id];

        return new self(
            'restricted',
            $evidence->code,
            $evidence->sha256,
            $evidence->size_bytes,
            $evidence->collected_at->toIso8601String(),
            $evidence->collector->username,
            $evidence->supersedes?->code,
            self::codes($evidence->supersededBy),
            $evidence->redactedFrom?->code,
            self::codes($evidence->redactedCopies),
            $evidence->custody()->count(),
            $leads,
            $namedMembers,
            $marking->tlp,
            $marking->pap,
        );
    }

    /**
     * @param  Collection<int, Evidence>  $items
     * @return list<string>
     */
    private static function codes(Collection $items): array
    {
        return array_values($items->map(static fn (Evidence $e): string => $e->code)->sort()->all());
    }
}
