<?php

declare(strict_types=1);

namespace App\Data;

use App\Nvd\NvdFeed;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NvdFeedData extends Data
{
    public function __construct(
        public string $name,
        public string $sha256,
        public ?string $last_modified,
        public int $cve_count,
        public string $fetched_at,
    ) {}

    public static function fromFeed(NvdFeed $feed): self
    {
        return new self($feed->name, $feed->sha256, $feed->last_modified?->toIso8601String(), $feed->cve_count, $feed->fetched_at->toIso8601String());
    }
}
