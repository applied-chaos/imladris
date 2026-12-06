<?php

declare(strict_types=1);

namespace App\Observations;

use App\Incidents\Incident;
use App\Observations\Kinds\ReferenceField;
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
    public function make(Incident $incident, Kind $kind, array $attributes, ?Observation $editing = null): Draft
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
        $related = [];
        foreach ($definition->references() as $field => $reference) {
            $found = $this->resolve($incident, $reference, $valid[$field] ?? null, $field);
            $related[$field] = $found;
            $refs[$field] = is_array($found) ? array_map(static fn (Observation $o): string => $o->code, $found) : $found?->code;
            $ids[$field] = is_array($found) ? array_map(static fn (Observation $o): string => $o->id, $found) : $found?->id;
            $codes[$field] = $refs[$field];
        }
        $definition->check($details + $valid, $refs);
        $definition->checkRelated($details + $valid, $related, $editing?->id);

        $hostId = self::single($ids['host'] ?? null);
        $targetId = self::single($ids['target'] ?? null);
        $rows = array_intersect_key($ids, $definition->rowReferences());
        $rowCodes = array_intersect_key($codes, $definition->rowReferences());

        return new Draft(
            $kind,
            $details,
            $hostId,
            $targetId,
            Draft::fit($definition->keyWith($details, $hostId, $targetId, $rows)),
            Draft::fit($definition->displayWith($details, self::single($codes['host'] ?? null), self::single($codes['target'] ?? null), $rowCodes)),
            $rows,
        );
    }

    /**
     * @param  array<string, string|list<string>|null>  $rows  row-backed reference fields as Observation ids
     */
    public function rehome(Observation $observation, ?Observation $host, ?Observation $target, array $rows = []): Draft
    {
        $definition = $observation->kind->definition();
        $codes = [];
        foreach ($rows as $field => $value) {
            $codes[$field] = $this->codesOf($value);
        }

        return new Draft(
            $observation->kind,
            $observation->details,
            $host?->id,
            $target?->id,
            Draft::fit($definition->keyWith($observation->details, $host?->id, $target?->id, $rows)),
            Draft::fit($definition->displayWith($observation->details, $host?->code, $target?->code, $codes)),
            $rows,
        );
    }

    /**
     * @return Observation|list<Observation>|null
     *
     * @throws ValidationException
     */
    private function resolve(Incident $incident, ReferenceField $reference, mixed $value, string $field): Observation|array|null
    {
        if (! $reference->list) {
            return is_string($value) ? $this->find($incident, $value, $reference->kinds, $field) : null;
        }
        $found = [];
        foreach (is_array($value) ? $value : [] as $position => $code) {
            if (! is_string($code)) {
                continue;
            }
            $one = $this->find($incident, $code, $reference->kinds, "{$field}.{$position}");
            if (isset($found[$one->id])) {
                throw ValidationException::withMessages(["{$field}.{$position}" => ["{$code} is listed twice."]]);
            }
            $found[$one->id] = $one;
        }

        return array_values($found);
    }

    /**
     * @param  string|list<string>|null  $value
     * @return string|list<string>|null
     */
    private function codesOf(string|array|null $value): string|array|null
    {
        $code = static function (string $id): string {
            $found = Observation::query()->whereKey($id)->value('code');

            return is_string($found) ? $found : $id;
        };

        return is_array($value) ? array_map($code, $value) : ($value === null ? null : $code($value));
    }

    /** @param string|list<string>|null $value */
    private static function single(string|array|null $value): ?string
    {
        return is_string($value) ? $value : null;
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
