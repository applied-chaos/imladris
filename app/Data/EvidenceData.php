<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\Evidence;
use App\Evidence\EvidenceStatus;
use App\Evidence\EvidenceType;
use App\OpenApi\StringList;
use App\Records\Marking;
use App\Records\Markings;
use App\Records\Pap;
use App\Records\Tlp;
use App\Tags\TagColour;
use App\Tags\Tags;
use App\Text\Markdown;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class EvidenceData extends Data
{
    /**
     * @param  list<string>  $superseded_by
     * @param  list<string>  $redacted_copies
     * @param  list<string>  $named_members  empty unless the item is restricted
     * @param  list<TagData>  $tags  only on the full view; a Restricted stub carries none
     * @param  TagColour|null  $highlight  the colour of the first coloured Tag in Tag order
     */
    public function __construct(
        public string $code,
        public string $title,
        public EvidenceType $type,
        public string $description,
        public string $description_html,
        public ?string $filename,
        public string $sha256,
        public int $size_bytes,
        public EvidenceStatus $status,
        public string $source_system,
        public string $collection_method,
        public string $collected_at,
        public string $collected_by,
        public string $saved_at,
        public ?string $supersedes,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $superseded_by,
        public int $custody_entries,
        public int $version,
        #[LiteralTypeScriptType('\'full\'')]
        public string $view,
        public ?string $redacted_from,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $redacted_copies,
        public bool $restricted,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $named_members,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public ?TagColour $highlight,
    ) {}

    /**
     * @param  list<string>  $namedMembers
     * @param  list<TagData>  $tags
     */
    public static function fromEvidence(Evidence $evidence, array $namedMembers = [], ?Marking $marking = null, array $tags = []): self
    {
        $marking ??= Markings::of([$evidence])[$evidence->id];

        return new self(
            $evidence->code,
            $evidence->title,
            $evidence->type,
            $evidence->description,
            Markdown::toHtml($evidence->description),
            $evidence->filename,
            $evidence->sha256,
            $evidence->size_bytes,
            $evidence->status,
            $evidence->source_system,
            $evidence->collection_method,
            $evidence->collected_at->toIso8601String(),
            $evidence->collector->username,
            $evidence->created_at->toIso8601String(),
            $evidence->supersedes?->code,
            array_values($evidence->supersededBy->map(static fn (Evidence $newer): string => $newer->code)->sort()->all()),
            $evidence->custody()->count(),
            $evidence->version,
            'full',
            $evidence->redactedFrom?->code,
            array_values($evidence->redactedCopies->map(static fn (Evidence $copy): string => $copy->code)->sort()->all()),
            $namedMembers !== [],
            $namedMembers,
            $marking->tlp,
            $marking->pap,
            $marking->tlpInherited,
            $marking->papInherited,
            $tags,
            Tags::highlight($tags),
        );
    }
}
