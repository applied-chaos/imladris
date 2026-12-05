<?php

declare(strict_types=1);

namespace App\Observations;

use App\Incidents\Incident;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Turns submitted attributes into a Draft: unknown fields refused, values validated and canonicalised, references resolved. */
final class Drafts
{
    /**
     * @param  array<string, mixed>  $attributes  every attribute of the Observation, not only the ones that changed
     *
     * @throws ValidationException
     */
    public function make(Incident $incident, Kind $kind, array $attributes): Draft
    {
        $definition = $kind->definition();
        $foreign = array_values(array_diff(array_keys($attributes), $definition->fields()));
        if ($foreign !== []) {
            throw ValidationException::withMessages(array_combine($foreign, array_map(
                static fn (string $field): array => ["A {$kind->value} has no {$field}."],
                $foreign,
            )));
        }

        $valid = [];
        foreach (Validator::make($definition->prepare($attributes), $definition->rules(), $definition->messages())->validate() as $field => $value) {
            $valid[(string) $field] = $value;
        }
        $details = $definition->normalise($valid);

        $refs = [];
        $ids = [];
        $codes = [];
        foreach ($definition->references() as $field => $kinds) {
            $code = $valid[$field] ?? null;
            $code = is_string($code) ? $code : null;
            $refs[$field] = $code;
            $target = $code === null ? null : $this->find($incident, $code, $kinds, $field);
            $ids[$field] = $target?->id;
            $codes[$field] = $target?->code;
        }
        $definition->check($details + $valid, $refs);

        $hostId = $ids['host'] ?? null;
        $targetId = $ids['target'] ?? null;

        return new Draft(
            $kind,
            $details,
            $hostId,
            $targetId,
            $definition->key($details, $hostId, $targetId),
            $definition->display($details, $codes['host'] ?? null, $codes['target'] ?? null),
        );
    }

    /**
     * Rebuilds a Draft for an existing Observation after its reference moved, keeping its details.
     *
     * @throws ValidationException
     */
    public function rehome(Observation $observation, ?Observation $host, ?Observation $target): Draft
    {
        $definition = $observation->kind->definition();

        return new Draft(
            $observation->kind,
            $observation->details,
            $host?->id,
            $target?->id,
            $definition->key($observation->details, $host?->id, $target?->id),
            $definition->display($observation->details, $host?->code, $target?->code),
        );
    }

    /**
     * @param  list<Kind>  $kinds
     *
     * @throws ValidationException
     */
    private function find(Incident $incident, string $code, array $kinds, string $field): Observation
    {
        $found = Observation::query()->live()->where('incident_id', $incident->id)->where('code', $code)->first();
        if ($found === null || ! in_array($found->kind, $kinds, true)) {
            $names = implode(' or ', array_map(static fn (Kind $kind): string => ucfirst($kind->value), $kinds));
            throw ValidationException::withMessages([$field => ["{$code} is not a {$names} in this Incident."]]);
        }

        return $found;
    }
}
