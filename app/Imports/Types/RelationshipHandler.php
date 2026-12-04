<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\Outcome;
use App\Imports\RecordError;
use App\Imports\RecordType;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Observations\Relationship;
use App\Observations\RelationshipType;
use App\Observations\Relationships;
use App\Records\Record;
use Illuminate\Support\Carbon;

final class RelationshipHandler extends RecordHandler
{
    public function __construct(private readonly Relationships $relationships, private readonly Observations $observations) {}

    public function type(): RecordType
    {
        return RecordType::Relationship;
    }

    public function model(): string
    {
        return Relationship::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Relationship;
    }

    public function apply(array $record, ApplyContext $ctx): Applied
    {
        $type = RelationshipType::tryFrom((string) $record['relationship_type']) ?? throw new RecordError("relationship_type {$record['relationship_type']} is not a known type");
        if ($type === RelationshipType::DuplicateOf) {
            throw new RecordError('duplicate-of is recorded by a Merge, not imported');
        }
        $source = $ctx->ref((string) $record['source'], RecordType::Observation);
        $target = $ctx->ref((string) $record['target'], RecordType::Observation);
        $start = is_string($record['start_time'] ?? null) ? $record['start_time'] : null;
        $stop = is_string($record['stop_time'] ?? null) ? $record['stop_time'] : null;

        $existing = Relationship::query()->where('incident_id', $ctx->incident->id)->where('type', $type->value)
            ->where('source_id', $this->observations->find($ctx->incident, $source)->id)
            ->where('target_id', $this->observations->find($ctx->incident, $target)->id)
            ->when($start === null, static fn ($q) => $q->whereNull('start_time'), static fn ($q) => $q->where('start_time', Carbon::parse($start)))
            ->when($stop === null, static fn ($q) => $q->whereNull('stop_time'), static fn ($q) => $q->where('stop_time', Carbon::parse($stop)))
            ->first();
        if ($existing !== null) {
            return new Applied($existing, $existing->code, Outcome::Matched);
        }

        $created = $this->relationships->record(
            $ctx->incident,
            $type,
            $source,
            $target,
            $start,
            $stop,
            is_int($record['confidence'] ?? null) ? $record['confidence'] : null,
            is_string($record['description'] ?? null) ? $record['description'] : '',
            $this->citations($record),
            $ctx->author,
        );
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Relationship);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        $out = [];
        foreach (Relationship::withTrashed()->whereIn('id', $ids)->get() as $r) {
            $names = Observation::withTrashed()->whereIn('id', [$r->source_id, $r->target_id])->pluck('code', 'id');
            $out[$r->id] = "{$names[$r->source_id]} {$r->type} {$names[$r->target_id]}";
        }

        return $out;
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::Relationship, $record->getKey())->get()->all());
    }

    public function needs(Record $record): array
    {
        assert($record instanceof Relationship);

        return [$record->source_id, $record->target_id];
    }
}
