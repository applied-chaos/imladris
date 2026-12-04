<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceRelatedData extends Data
{
    public function __construct(public string $code, public RefKind $kind, public string $name, public ?string $external_id) {}

    public static function fromItem(ReferenceItem $item): self
    {
        return new self($item->code, $item->kind, $item->name, $item->external_id);
    }
}
