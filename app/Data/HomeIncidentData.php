<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Role;
use App\OpenApi\EnumList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Incident on Home: the viewer's Roles on it and what waits for them there; a count is null where the viewer cannot open its page. */
#[TypeScript]
final class HomeIncidentData extends Data
{
    /** @param  list<Role>  $roles */
    public function __construct(
        public string $reference,
        public string $title,
        #[EnumList(Role::class), LiteralTypeScriptType('App.Incidents.Role[]')]
        public array $roles,
        public ?int $review,
        public ?int $open_investigations,
    ) {}
}
