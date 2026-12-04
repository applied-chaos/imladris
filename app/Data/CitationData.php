<?php

declare(strict_types=1);

namespace App\Data;

use App\Citations\Citation;
use App\Citations\Stance;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CitationData extends Data
{
    public function __construct(
        public string $id,
        public string $evidence,
        public string $evidence_title,
        public Stance $stance,
        public string $locator,
        public string $excerpt,
        public string $cited_by,
        public string $cited_at,
        public int $version,
    ) {}

    public static function fromCitation(Citation $citation): self
    {
        return new self(
            $citation->id,
            $citation->evidence->code,
            $citation->evidence->title,
            $citation->stance,
            $citation->locator,
            $citation->excerpt,
            $citation->author->username,
            (string) $citation->created_at?->toIso8601String(),
            $citation->version,
        );
    }
}
