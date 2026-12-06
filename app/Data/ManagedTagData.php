<?php

declare(strict_types=1);

namespace App\Data;

use App\Tags\Tag;
use App\Tags\TagColour;
use App\Tags\TagScope;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Tag as the management screens see it: its version and how many live records carry it. */
#[TypeScript]
final class ManagedTagData extends Data
{
    public function __construct(
        public string $name,
        public ?TagColour $color,
        public TagScope $scope,
        public bool $exportable,
        public int $version,
        public int $uses,
    ) {}

    public static function fromTag(Tag $tag, int $uses): self
    {
        return new self($tag->name, $tag->color, $tag->scope(), $tag->exportable, $tag->version, $uses);
    }
}
