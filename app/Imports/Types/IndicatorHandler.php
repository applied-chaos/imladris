<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Indicators\Indicator;
use App\Indicators\IndicatorLink;
use App\Indicators\IndicatorRelation;
use App\Indicators\Indicators;
use App\Indicators\NewIndicator;
use App\Indicators\PatternCheck;
use App\Records\Record;

/**
 * Indicators (ADR 0033), matched on the pattern type and canonical pattern, which never change. An existing one keeps its
 * fields and gains the bundle's new Citations; the Review State rule is the common one.
 */
final class IndicatorHandler extends RecordHandler
{
    public function __construct(private readonly Indicators $indicators) {}

    public function type(): RecordType
    {
        return RecordType::Indicator;
    }

    public function model(): string
    {
        return Indicator::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Indicator;
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $links = [];
        foreach ([IndicatorRelation::BasedOn->value => $record->strings('based_on'), IndicatorRelation::Indicates->value => $record->strings('indicates')] as $relation => $codes) {
            foreach ($codes as $code) {
                $links[] = ['relation' => $relation, 'code' => isset($ctx->records[$code]) ? $ctx->ref($code, RecordType::Observation) : $code];
            }
        }
        $new = NewIndicator::fromInput([
            'name' => $record->string('name'),
            'description' => $record->string('description'),
            'pattern_type' => $record->string('pattern_type'),
            'pattern' => $record->string('pattern'),
            'pattern_version' => $record->optionalString('pattern_version'),
            'valid_from' => $record->optionalString('valid_from'),
            'valid_until' => $record->optionalString('valid_until'),
            'indicator_types' => $record->strings('indicator_types'),
            'kill_chain_phases' => $record->strings('kill_chain_phases'),
            'confidence' => $record->optionalInt('confidence'),
            'links' => $links,
            'citations' => $record->maps('citations'),
        ]);

        $canonical = PatternCheck::canonical($new->patternType, $new->pattern);
        $same = Indicator::query()->where('incident_id', $ctx->incident->id)->where('pattern_type', $new->patternType)->whereRaw('md5(pattern) = md5(?)', [$canonical])->first();
        if ($same !== null) {
            return $this->matched($same, $same->code, $record, $ctx);
        }

        $created = $this->indicators->record($ctx->incident, $new, $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Indicator);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        return $this->column(Indicator::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return [
            ...Citation::withTrashed()->on(ClaimType::Indicator, $record->id)->get()->all(),
            ...IndicatorLink::withTrashed()->where('indicator_id', $record->id)->get()->all(),
        ];
    }

    public function needs(Record $record): array
    {
        return array_values(array_filter(array_map(static fn (mixed $id): ?string => is_string($id) ? $id : null, IndicatorLink::withTrashed()->where('indicator_id', $record->id)->pluck('observation_id')->all())));
    }
}
