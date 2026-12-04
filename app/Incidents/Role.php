<?php

declare(strict_types=1);

namespace App\Incidents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A member's role in one Incident. Admin is a system role (`Principal::is_admin`) that grants no Incident access. */
#[TypeScript]
enum Role: string
{
    case Viewer = 'viewer';
    case Analyst = 'analyst';
    case Lead = 'lead';

    public function atLeast(self $minimum): bool
    {
        return $this->rank() >= $minimum->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Viewer => 0,
            self::Analyst => 1,
            self::Lead => 2,
        };
    }
}
