<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\Outcome;
use App\Imports\RecordError;
use App\Imports\RecordType;
use App\Observations\Drafts;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Records\Record;

final class ObservationHandler extends RecordHandler
{
    /** Kinds whose names are often written two ways (a Host with or without its domain), so a near match is flagged for Merge. */
    private const array FUZZY = [Kind::Host, Kind::DomainName, Kind::UserAccount, Kind::Identity, Kind::ThreatActor];

    private const array REFERENCES = ['host', 'target'];

    public function __construct(
        private readonly Observations $observations,
        private readonly Drafts $drafts,
        private readonly ClaimCitations $claimCitations,
    ) {}

    public function type(): RecordType
    {
        return RecordType::Observation;
    }

    public function model(): string
    {
        return Observation::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Observation;
    }

    public function order(array $records): array
    {
        $byId = [];
        foreach ($records as $record) {
            $byId[(string) $record['id']] = $record;
        }
        $ordered = [];
        $state = [];
        $visit = function (array $record) use (&$visit, &$ordered, &$state, $byId): void {
            $id = (string) $record['id'];
            if (($state[$id] ?? 0) !== 0) {
                return; // a cycle is reported when the references cannot be resolved
            }
            $state[$id] = 1;
            foreach ($this->references($record) as $needed) {
                if (isset($byId[$needed])) {
                    $visit($byId[$needed]);
                }
            }
            $state[$id] = 2;
            $ordered[] = $record;
        };
        foreach ($byId as $record) {
            $visit($record);
        }

        return $ordered;
    }

    public function apply(array $record, ApplyContext $ctx): Applied
    {
        $data = $record['data'];
        assert(is_array($data));
        $kind = is_string($data['kind'] ?? null) ? Kind::tryFrom($data['kind']) : null;
        if ($kind === null) {
            throw new RecordError('data.kind must be one of '.implode(', ', array_map(static fn (Kind $k): string => $k->value, Kind::cases())));
        }
        unset($data['kind']);
        foreach ($this->references($record) as $field => $value) {
            $data[$field] = $ctx->ref($value, RecordType::Observation);
        }

        $draft = $this->drafts->make($ctx->incident, $kind, $data);
        $found = Observation::query()->where('incident_id', $ctx->incident->id)->where('kind', $kind)->where('natural_key', $draft->key)
            ->orderByRaw('merged_into_id is null desc')->first();
        while ($found?->merged_into_id !== null) {
            $found = Observation::query()->find($found->merged_into_id);
        }
        if ($found !== null) {
            return new Applied($found, $found->code, Outcome::Matched);
        }

        $created = $this->observations->record($ctx->incident, $kind, $data, $ctx->author);
        $this->claimCitations->addAll($ctx->incident, ClaimType::Observation, $created->id, $this->citations($record), $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Observation);
        $twin = $this->likelyDuplicate($settled);

        return new Applied($settled, $settled->code, Outcome::Created, $twin === null ? [] : ["duplicates {$twin}"]);
    }

    public function describe(array $ids): array
    {
        return array_map(strval(...), Observation::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::Observation, $record->getKey())->get()->all());
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, string>
     */
    private function references(array $record): array
    {
        $data = $record['data'];
        assert(is_array($data));
        $found = [];
        foreach (self::REFERENCES as $field) {
            if (is_string($data[$field] ?? null)) {
                $found[$field] = $data[$field];
            }
        }

        return $found;
    }

    private function likelyDuplicate(Observation $new): ?string
    {
        if (! in_array($new->kind, self::FUZZY, true)) {
            return null;
        }
        $wanted = $this->fold($new->kind, $new->name);
        foreach (Observation::query()->live()->where('incident_id', $new->incident_id)->where('kind', $new->kind)->whereKeyNot($new->id)->orderBy('code')->get() as $other) {
            if ($this->fold($new->kind, $other->name) === $wanted) {
                return $other->code;
            }
        }

        return null;
    }

    /** A Host is the same machine with or without its domain suffix. */
    private function fold(Kind $kind, string $name): string
    {
        $folded = mb_strtolower(trim($name));

        return $kind === Kind::Host ? explode('.', $folded)[0] : $folded;
    }
}
