<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use Illuminate\Support\Str;

/** Fixtures for tests of Assertions: Entities and Observations to point at, and proposal bodies. */
final class Asserted
{
    public static function path(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/assertions{$suffix}";
    }

    /** A registered Entity with a unique hostname. */
    public static function host(?Principal $by = null): Entity
    {
        $name = 'host-'.Str::lower(Str::random(8));

        return Estate::register(strtoupper($name), Estate::identifier(IdentifierNamespace::Hostname, $name), $by);
    }

    /** An Observation on the Incident (one authentication event for `$user`), stored through the API. */
    public static function observation(Incident $incident, Principal $by, string $user = 'deploy'): Observation
    {
        $item = Observed::evidence($incident, by: $by);
        $response = Api::as($by)->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication($user)]))->assertCreated();

        return Observation::query()->findOrFail(Json::string($response, 'observation.id'));
    }

    /**
     * A complete proposal: an `execution` claim about `$subject`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Entity $subject, array $overrides = []): array
    {
        return [
            'type' => 'execution',
            'statement' => 'A payload ran on the host.',
            'subject' => ['kind' => 'entity', 'id' => $subject->reference],
            ...$overrides,
        ];
    }

    /** @return array{relation: string, observation: string} */
    public static function supports(Observation $observation, string $relation = 'supports'): array
    {
        return ['relation' => $relation, 'observation' => $observation->reference];
    }
}
