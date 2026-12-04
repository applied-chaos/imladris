<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordError;
use App\Imports\RecordType;
use App\Observations\Observation;
use App\Records\Record;
use App\Timeline\ClockSkew;
use App\Timeline\ClockSkews;

final class ClockSkewHandler extends RecordHandler
{
    public function __construct(private readonly ClockSkews $skews) {}

    public function type(): RecordType
    {
        return RecordType::ClockSkew;
    }

    public function model(): string
    {
        return ClockSkew::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::ClockSkew;
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $code = $ctx->ref($record->string('host'), RecordType::Observation);
        $host = $this->skews->host($ctx->incident, $code);
        $offset = $record->optionalInt('offset_seconds') ?? 0;

        $current = ClockSkew::query()->where('host_id', $host->id)->first();
        if ($current !== null) {
            if ($current->offset_seconds !== $offset) {
                throw new RecordError("{$code} already has a Clock Skew of {$current->offset_seconds} s; clear it first");
            }

            return $this->matched($current, $current->code, $record, $ctx);
        }

        $cites = $this->citations($record);
        if ($cites === []) {
            throw new RecordError('a Clock Skew needs at least one Citation');
        }
        $created = $this->skews->replace($ctx->incident, $host, $offset, $record->string('note'), $cites, $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof ClockSkew);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        $out = [];
        foreach (ClockSkew::withTrashed()->whereIn('id', $ids)->get() as $skew) {
            $name = Observation::withTrashed()->whereKey($skew->host_id)->value('name');
            $out[$skew->id] = (is_string($name) ? $name : '').sprintf(' %+d s', $skew->offset_seconds);
        }

        return $out;
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::ClockSkew, $record->id)->get()->all());
    }

    public function needs(Record $record): array
    {
        assert($record instanceof ClockSkew);

        return [$record->host_id];
    }
}
