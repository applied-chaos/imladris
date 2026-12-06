<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\RefKind;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An item with what it relates to; the item's own fields are repeated flat so a list row and a detail read alike. */
#[TypeScript]
final class ReferenceDetailData extends Data
{
    /**
     * @param  list<ReferenceRelatedData>  $uses
     * @param  list<ReferenceRelatedData>  $used_by
     * @param  list<ReferenceRelatedData>  $attributed_to
     * @param  list<ReferenceHistoryData>  $history
     */
    public function __construct(
        public string $code,
        public RefKind $kind,
        public string $name,
        public ?string $external_id,
        public string $description,
        public string $description_html,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public object $attributes,
        public int $version,
        public string $updated_at,
        public int $attack_patterns,
        #[DataCollectionOf(ReferenceRelatedData::class)]
        public array $uses,
        #[DataCollectionOf(ReferenceRelatedData::class)]
        public array $used_by,
        #[DataCollectionOf(ReferenceRelatedData::class)]
        public array $attributed_to,
        #[DataCollectionOf(ReferenceHistoryData::class)]
        public array $history,
    ) {}

    /**
     * @param  list<ReferenceRelatedData>  $uses
     * @param  list<ReferenceRelatedData>  $usedBy
     * @param  list<ReferenceRelatedData>  $attributedTo
     * @param  list<ReferenceHistoryData>  $history
     */
    public static function withRelations(ReferenceItemData $item, array $uses, array $usedBy, array $attributedTo, array $history): self
    {
        return new self(
            $item->code, $item->kind, $item->name, $item->external_id, $item->description, $item->description_html, $item->attributes,
            $item->version, $item->updated_at, $item->attack_patterns, $uses, $usedBy, $attributedTo, $history,
        );
    }
}
