<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MemberData extends Data
{
    public function __construct(
        public string $username,
        public string $display_name,
        public Role $role,
        public string $added_by,
        public string $added_at,
        public int $version,
        public ?Tlp $tlp,
        public ?Pap $pap,
    ) {}

    public static function fromMember(IncidentMember $member): self
    {
        return new self(
            $member->principal->username,
            $member->principal->display_name,
            $member->role,
            $member->adder->username,
            (string) $member->created_at?->toIso8601String(),
            $member->version,
            $member->tlp,
            $member->pap,
        );
    }
}
