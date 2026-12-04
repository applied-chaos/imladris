<?php

declare(strict_types=1);

namespace App\Findings;

use App\Findings\Support\NodeKind;

/** What a Finding can cite besides Evidence, which goes through `Citations`. */
enum LinkTarget: string
{
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Event = 'event';

    public function prefix(): string
    {
        return match ($this) {
            self::Relationship => 'RL',
            self::Finding => 'FD',
            self::Event => 'EVT',
        };
    }

    public function nodeKind(): NodeKind
    {
        return match ($this) {
            self::Relationship => NodeKind::Relationship,
            self::Finding => NodeKind::Finding,
            self::Event => NodeKind::Event,
        };
    }
}
