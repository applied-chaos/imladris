<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Incidents\Standing;
use App\OpenApi\EnumList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Incident as the caller sees it: `roles` and `capabilities` are what they hold on it, direct or inherited, so a client
 * can show or hide actions. `purged` is true once an Administrator Purged it: only the reference and tombstone remain. `parent_id` may name an Incident the caller cannot see; treat it as a root then.
 */
#[TypeScript]
final class IncidentData extends Data
{
    /**
     * @param  list<Role>  $roles
     * @param  list<Capability>  $capabilities
     */
    public function __construct(
        public string $id,
        public string $reference,
        public ?string $parent_id,
        public ?string $parent_reference,
        public string $title,
        public ?string $summary,
        public int $version,
        public bool $purged,
        public string $created_at,
        #[EnumList(Role::class), LiteralTypeScriptType('App.Incidents.Role[]')]
        public array $roles,
        #[EnumList(Capability::class), LiteralTypeScriptType('App.Incidents.Capability[]')]
        public array $capabilities,
    ) {}

    public static function fromIncident(Incident $incident, Standing $standing): self
    {
        return new self(
            $incident->id,
            $incident->reference,
            $incident->parent_id,
            $incident->parent?->reference,
            $incident->title,
            $incident->summary,
            $incident->version,
            $incident->purged_at !== null,
            $incident->created_at->toIso8601String(),
            $standing->roles($incident),
            $standing->capabilities($incident),
        );
    }
}
