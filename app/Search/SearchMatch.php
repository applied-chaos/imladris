<?php

declare(strict_types=1);

namespace App\Search;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why a result is in the list: its display reference or UUID was typed, an Entity Identifier named it, the text matched, or only the filters did. */
#[TypeScript]
enum SearchMatch: string
{
    case Reference = 'reference';
    case Identifier = 'identifier';
    case Text = 'text';
    case Filter = 'filter';
}
