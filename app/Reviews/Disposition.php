<?php

declare(strict_types=1);

namespace App\Reviews;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an Assertion stands (Glossary). A Review sets all but Proposed (no Review yet) and Withdrawn (the proposer's Revision). */
#[TypeScript]
enum Disposition: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case Disputed = 'disputed';
    case Refuted = 'refuted';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';
}
