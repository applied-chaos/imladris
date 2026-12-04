<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One entry of the Overview's "Needs attention" list; `kind` is `finding_unsupported|finding_refuted|evidence_pending|token_expiring`. */
#[TypeScript]
final class AttentionItemData extends Data
{
    public function __construct(public string $kind, public string $code, public string $title, public string $detail) {}
}
