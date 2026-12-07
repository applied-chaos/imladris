<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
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
            $byId[$record->id()] = $record;
        }
        $ordered = [];
        $state = [];
        $visit = function (BundleRecord $record) use (&$visit, &$ordered, &$state, $byId): void {
            $id = $record->id();
            if (($state[$id] ?? 0) !== 0) {
                return; // a cycle is reported when the references cannot be resolved
            }
            $state[$id] = 1;
            foreach ($this->referenced($record) as $needed) {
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

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $data = $record->map('data');
        $kind = is_string($data['kind'] ?? null) ? Kind::tryFrom($data['kind']) : null;
        if ($kind === null) {
            throw new RecordError('data.kind must be one of '.implode(', ', array_map(static fn (Kind $k): string => $k->value, Kind::cases())));
        }
        unset($data['kind']);
        foreach ($this->references($record) as $field => $value) {
            $data[$field] = is_array($value)
                ? array_map(static fn (string $one): string => $ctx->ref($one, RecordType::Observation), $value)
                : $ctx->ref($value, RecordType::Observation);
        }

        $draft = $this->drafts->make($ctx->incident, $kind, $data);
        $found = Observation::query()->where('incident_id', $ctx->incident->id)->where('kind', $kind)->where('natural_key', $draft->key)
            ->orderByRaw('merged_into_id is null desc')->first();
        while ($found?->merged_into_id !== null) {
            $found = Observation::query()->find($found->merged_into_id);
        }
        if ($found !== null) {
            return $this->matched($found, $found->code, $record, $ctx);
        }

        $created = $this->observations->record($ctx->incident, $kind, [...$data, ...($record->has('category') ? ['category' => $record->optionalString('category')] : [])], $ctx->author);
        $this->claimCitations->addAll($ctx->incident, ClaimType::Observation, $created->id, $this->citations($record), $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Observation);
        $twin = $this->likelyDuplicate($settled, $ctx);

        return new Applied($settled, $settled->code, Outcome::Created, $twin === null ? [] : ["duplicates {$twin}"]);
    }

    public function describe(array $ids): array
    {
        return $this->column(Observation::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::Observation, $record->id)->get()->all());
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function references(BundleRecord $record): array
    {
        $data = $record->map('data');
        $kind = is_string($data['kind'] ?? null) ? Kind::tryFrom($data['kind']) : null;
        $found = [];
        foreach ($kind === null ? [] : array_keys($kind->definition()->references()) as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $found[$field] = $value;
            } elseif (is_array($value)) {
                $found[$field] = array_values(array_filter($value, is_string(...)));
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function referenced(BundleRecord $record): array
    {
        return array_merge(...array_map(static fn (string|array $v): array => is_array($v) ? $v : [$v], array_values($this->references($record))));
    }

    private function likelyDuplicate(Observation $new, ApplyContext $ctx): ?string
    {
        if (! in_array($new->kind, self::FUZZY, true)) {
            return null;
        }

        return $ctx->foldedTwin($new->kind, $this->fold($new->kind, $new->name), $new->code, function () use ($new): iterable {
            $others = Observation::query()->live()->where('incident_id', $new->incident_id)->where('kind', $new->kind)->whereKeyNot($new->id)
                ->get(['name', 'code']);
            foreach ($others as $other) {
                yield [$this->fold($new->kind, $other->name), $other->code];
            }
        });
    }

    /** A Host is the same machine with or without its domain suffix. */
    private function fold(Kind $kind, string $name): string
    {
        $folded = mb_strtolower(trim($name));

        return $kind === Kind::Host ? explode('.', $folded)[0] : $folded;
    }
}
