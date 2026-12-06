<?php

declare(strict_types=1);

namespace App\Observations;

use App\Filters\CommonFields;
use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Tags\Taggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class VerdictFilters
{
    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            ...CommonFields::for(Taggable::Verdict, 'verdicts'),
            Fields::enum('verdict', VerdictValue::class, 'verdicts.verdict'),
            self::observation(),
        ], ['verdicts.code']);
    }

    /** `observation:HO-001`, tombstoned Observations included. */
    private static function observation(): FilterField
    {
        return new FilterField(
            'observation',
            static fn (string $v): ?string => preg_match('/^[A-Z]{2}-\d+$/i', $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, mixed $c, mixed $code): void {
                $q->whereIn('verdicts.observation_id', DB::table('observations')->select('id')
                    ->whereColumn('observations.incident_id', 'verdicts.incident_id')->where('observations.code', $code));
            },
        );
    }
}
