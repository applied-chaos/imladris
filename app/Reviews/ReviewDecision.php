<?php

declare(strict_types=1);

namespace App\Reviews;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a Reviewer decides about one Assertion Revision (Glossary: Review). */
#[TypeScript]
enum ReviewDecision: string
{
    case Accept = 'accept';
    case Dispute = 'dispute';
    case Refute = 'refute';
    case Supersede = 'supersede';

    public function disposition(): Disposition
    {
        return match ($this) {
            self::Accept => Disposition::Accepted,
            self::Dispute => Disposition::Disputed,
            self::Refute => Disposition::Refuted,
            self::Supersede => Disposition::Superseded,
        };
    }
}
