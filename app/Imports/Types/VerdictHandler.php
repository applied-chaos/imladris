<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Findings\Support\NodeKind;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Observations\Verdict;
use App\Observations\Verdicts;
use App\Observations\VerdictValue;
use App\Records\Record;

final class VerdictHandler extends RecordHandler
{
    public function __construct(private readonly Verdicts $verdicts, private readonly Observations $observations) {}

    public function type(): RecordType
    {
        return RecordType::Verdict;
    }

    public function model(): string
    {
        return Verdict::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Verdict;
    }

    public function supportNode(): NodeKind
    {
        return NodeKind::Verdict;
    }

    public function apply(array $record, ApplyContext $ctx): Applied
    {
        $observation = $this->observations->find($ctx->incident, $ctx->ref((string) $record['observation'], RecordType::Observation));
        $value = VerdictValue::from((string) $record['verdict']);

        $existing = Verdict::query()->where('incident_id', $ctx->incident->id)->where('observation_id', $observation->id)->where('verdict', $value)->first();
        if ($existing !== null) {
            return new Applied($existing, $existing->code, Outcome::Matched);
        }

        $created = $this->verdicts->record($ctx->incident, $observation, $value, is_int($record['confidence'] ?? null) ? $record['confidence'] : null, $this->citations($record), $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Verdict);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        $out = [];
        foreach (Verdict::withTrashed()->whereIn('id', $ids)->get() as $v) {
            $name = Observation::withTrashed()->whereKey($v->observation_id)->value('name');
            $out[$v->id] = (is_string($name) ? $name : '').' is '.$v->verdict->value;
        }

        return $out;
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::Verdict, $record->getKey())->get()->all());
    }

    public function needs(Record $record): array
    {
        assert($record instanceof Verdict);

        return [$record->observation_id];
    }
}
