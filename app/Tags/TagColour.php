<?php

declare(strict_types=1);

namespace App\Tags;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The palette a Tag may carry; a record with a coloured Tag is a Highlight (GLOSSARY). */
#[TypeScript]
enum TagColour: string
{
    case Red = 'red';
    case Orange = 'orange';
    case Amber = 'amber';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Purple = 'purple';
    case Pink = 'pink';
}
