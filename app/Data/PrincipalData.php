<?php

declare(strict_types=1);

namespace App\Data;

use App\Accounts\Avatars;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PrincipalData extends Data
{
    public function __construct(
        public string $id,
        public PrincipalKind $kind,
        public string $username,
        public string $display_name,
        public bool $is_admin,
        public ?string $avatar_url,
    ) {}

    public static function fromPrincipal(Principal $principal): self
    {
        return new self(
            $principal->id,
            $principal->kind,
            $principal->username,
            $principal->effectiveName(),
            $principal->is_admin,
            $principal->kind === PrincipalKind::Human ? app(Avatars::class)->activeUrl($principal) : null,
        );
    }
}
