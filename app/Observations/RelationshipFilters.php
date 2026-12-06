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

final class RelationshipFilters
{
    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            ...CommonFields::for(Taggable::Relationship, 'relationships'),
            Fields::enum('type', RelationshipType::class, 'relationships.type'),
            self::observation(),
        ], ['relationships.code', 'relationships.description']);
    }

    /** `observation:HO-001` matches a Relationship with that Observation at either end, tombstoned ones included. */
    private static function observation(): FilterField
    {
        return new FilterField(
            'observation',
            static fn (string $v): ?string => preg_match('/^[A-Z]{2}-\d+$/i', $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, mixed $c, mixed $code): void {
                $ids = DB::table('observations')->select('id')->whereColumn('observations.incident_id', 'relationships.incident_id')->where('observations.code', $code);
                $q->where(static fn (Builder $w) => $w->whereIn('relationships.source_id', $ids)->orWhereIn('relationships.target_id', $ids));
            },
        );
    }
}
