<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One entry of the Overview's "Needs attention" list; . */
#[TypeScript]
final class AttentionItemData extends Data
{
    public function __construct(public AttentionKind $kind, public string $code, public string $title, public string $detail) {}
}
