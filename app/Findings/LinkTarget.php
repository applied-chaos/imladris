<?php

declare(strict_types=1);

namespace App\Findings;

use App\Findings\Support\NodeKind;

/** What a Finding can cite besides Evidence, which goes through `Citations`. A later ticket adds Events here. */
enum LinkTarget: string
{
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';

    public function prefix(): string
    {
        return match ($this) {
            self::Relationship => 'RL',
            self::Finding => 'FD',
            self::Verdict => 'VD',
            self::ReferenceLink => 'LK',
        };
    }

    public function nodeKind(): NodeKind
    {
        return match ($this) {
            self::Relationship => NodeKind::Relationship,
            self::Finding => NodeKind::Finding,
            self::Verdict => NodeKind::Verdict,
            self::ReferenceLink => NodeKind::ReferenceLink,
        };
    }
}
