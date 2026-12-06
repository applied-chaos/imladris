<?php

declare(strict_types=1);

namespace App\Data;

use App\Tags\Tag;
use App\Tags\TagColour;
use App\Tags\TagScope;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TagData extends Data
{
    public function __construct(
        public string $name,
        public ?TagColour $color,
        public TagScope $scope,
    ) {}

    public static function fromTag(Tag $tag): self
    {
        return new self($tag->name, $tag->color, $tag->scope());
    }
}
