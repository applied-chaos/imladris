<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use App\Text\Markdown;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceItemData extends Data
{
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
    ) {}

    public static function fromItem(ReferenceItem $item, int $attackPatterns): self
    {
        return new self(
            $item->code,
            $item->kind,
            $item->name,
            $item->external_id,
            $item->description,
            Markdown::toHtml($item->description),
            (object) $item->details,
            $item->version,
            $item->updated_at->toIso8601String(),
            $attackPatterns,
        );
    }
}
