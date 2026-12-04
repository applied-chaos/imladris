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
        public string $sha256,
        public Stance $stance,
        public string $locator,
        public string $excerpt,
        public string $cited_by,
        public string $cited_at,
        public bool $restricted,
        public int $version,
    ) {}

    /** @param bool $restricted Restricted Evidence the viewer is not named on: its title, locator and excerpt are blank; the SHA-256 stays, as on the Evidence hash-only view */
    public static function fromCitation(Citation $citation, bool $restricted): self
    {
        return new self(
            $citation->id,
            $citation->evidence->code,
            $restricted ? '' : $citation->evidence->title,
            $citation->evidence->sha256,
            $citation->stance,
            $restricted ? '' : $citation->locator,
            $restricted ? '' : $citation->excerpt,
            $citation->author->username,
            $citation->created_at->toIso8601String(),
            $restricted,
            $citation->version,
        );
    }
}
