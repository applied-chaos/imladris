<?php

declare(strict_types=1);

namespace App\Review;

use App\Categories\CategorySubject;
use App\Filters\CommonFields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Tags\Taggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The review queue is one query per `ReviewKind`, so each kind gets its own registry over its own table: `kind:` is
 * constant per query (true for its own kind, false for the rest), Tags use that kind's `Taggable`, and only
 * Observations and Events have a Category list.
 */
final class ReviewFilters
{
    /** @var array<string, FilterRegistry> */
    private static array $registries = [];

    public static function registry(ReviewKind $kind): FilterRegistry
    {
        return self::$registries[$kind->value] ??= self::build($kind);
    }

    private static function build(ReviewKind $kind): FilterRegistry
    {
        $table = (new ($kind->model()))->getTable();
        $type = Taggable::from($kind->value);
        $category = match ($kind) {
            ReviewKind::Observation => CategorySubject::Observation,
            ReviewKind::Event => CategorySubject::Event,
            default => null,
        };

        return new FilterRegistry([
            ...CommonFields::for($type, $table, $category),
            self::kind($kind),
            self::agent($table),
            self::import($table),
        ], ["{$table}.code", ...self::textColumns($kind, $table)]);
    }

    /** @return list<string> */
    private static function textColumns(ReviewKind $kind, string $table): array
    {
        return match ($kind) {
            ReviewKind::Finding => ["{$table}.statement"],
            ReviewKind::Observation, ReviewKind::CourseOfAction, ReviewKind::Indicator => ["{$table}.name"],
            ReviewKind::Event => ["{$table}.title"],
            default => [],
        };
    }

    private static function kind(ReviewKind $own): FilterField
    {
        return new FilterField(
            'kind',
            static fn (string $v): ?ReviewKind => ReviewKind::tryFrom(str_replace('-', '_', strtolower($v))),
            static function (Builder $q, mixed $c, mixed $wanted) use ($own): void {
                $wanted === $own ? $q->whereRaw('true') : $q->whereRaw('false');
            },
            values: array_map(static fn (ReviewKind $k): string => $k->value, ReviewKind::cases()),
        );
    }

    /** `agent:name` is the author's username, `agent:agent` (or `author:agent`) any Agent. */
    private static function agent(string $table): FilterField
    {
        return new FilterField(
            'agent',
            static fn (string $v): string => strtolower($v),
            static function (Builder $q, mixed $c, mixed $name) use ($table): void {
                $q->whereIn("{$table}.author_id", Principal::query()->select('id')->when(
                    $name === 'agent',
                    static fn (Builder $p) => $p->where('kind', PrincipalKind::Agent),
                    static fn (Builder $p) => $p->whereRaw('lower(username) = ?', [$name]),
                ));
            },
            hint: 'username, or agent',
        );
    }

    /** `import:IM-001` matches the records that live Import created. */
    private static function import(string $table): FilterField
    {
        return new FilterField(
            'import',
            static fn (string $v): ?string => preg_match('/^IM-\d+$/i', $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, mixed $c, mixed $code) use ($table): void {
                $q->whereIn("{$table}.id", DB::table('import_records')
                    ->join('imports', 'imports.id', '=', 'import_records.import_id')
                    ->where('import_records.outcome', 'created')->whereNull('imports.deleted_at')
                    ->where('imports.code', $code)->select('import_records.record_id'));
            },
            hint: 'IM-001',
        );
    }
}
