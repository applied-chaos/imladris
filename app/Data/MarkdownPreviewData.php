<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Markdown rendered by the same renderer as every long-text field. */
#[TypeScript]
final class MarkdownPreviewData extends Data
{
    public function __construct(public string $html) {}
}
