<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Models\Principal;

/** Bodies and fixtures for tests that record Actions. */
final class Acted
{
    public static function path(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/actions{$suffix}";
    }

    /** A server Entity of the estate, authored by `$author`. */
    public static function server(string $name, Principal $author, ?string $host = null): Entity
    {
        return Estate::register($name, Estate::identifier(IdentifierNamespace::Hostname, $host ?? strtolower($name)), $author);
    }

    /**
     * A complete body recording an Action on `$target`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Entity $target, array $overrides = []): array
    {
        return [
            'summary' => 'Isolate WEB-03 from the network',
            'actor' => 'SOC on-call',
            'purpose' => 'containment',
            'status' => 'planned',
            'targets' => [$target->reference],
            ...$overrides,
        ];
    }
}
