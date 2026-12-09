<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entities;
use App\Entities\Entity;
use App\Entities\EntityIdentifier;
use App\Entities\EntityKind;
use App\Entities\EntityPayload;
use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Models\Principal;
use App\Revisions\RevisionContext;
use Carbon\CarbonImmutable;

/** Entities for tests of anything that reads the registry. */
final class Estate
{
    /** A new person holding `$role` on a new Incident: enough for the estate-wide Entity Capabilities. */
    public static function person(Role $role = Role::Investigator): Principal
    {
        return Incidents::holding($role, Incidents::create());
    }

    /** An identifier over `[$from, $to)`; either bound may be null. */
    public static function identifier(IdentifierNamespace $namespace, string $value, ?string $from = null, ?string $to = null, string $source = 'test'): EntityIdentifier
    {
        return new EntityIdentifier($namespace, $value, $from === null ? null : new CarbonImmutable($from), $to === null ? null : new CarbonImmutable($to), $source);
    }

    /** Registers an Entity directly (no HTTP), authored by `$author` or a new Investigator. */
    public static function register(string $name, EntityIdentifier $identifier, ?Principal $author = null, EntityKind $kind = EntityKind::Server): Entity
    {
        return app(Entities::class)->register(
            new EntityPayload($kind, $name, null, [$identifier]),
            new RevisionContext($author ?? self::person(), null, null),
        );
    }

    /**
     * An Entity as the API takes it.
     *
     * @param  list<array<string, mixed>>  $identifiers
     * @return array<string, mixed>
     */
    public static function body(string $name, array $identifiers, string $kind = 'server'): array
    {
        return ['kind' => $kind, 'name' => $name, 'identifiers' => $identifiers];
    }

    /** @return array<string, mixed> */
    public static function host(string $value, ?string $from = null, ?string $to = null, string $namespace = 'hostname'): array
    {
        return ['namespace' => $namespace, 'value' => $value, 'valid_from' => $from, 'valid_to' => $to, 'source' => 'test'];
    }
}
