<?php

declare(strict_types=1);

namespace App\Records;

use App\Models\Principal;
use App\Models\PrincipalKind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Whether a claim has been checked (ADR 0003). */
#[TypeScript]
enum ReviewState: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    /** Every claim starts here: Agents propose, people accept their own. */
    public static function initialFor(Principal $author): self
    {
        return $author->kind === PrincipalKind::Agent ? self::Proposed : self::Accepted;
    }
}
