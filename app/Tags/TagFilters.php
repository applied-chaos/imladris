<?php

declare(strict_types=1);

namespace App\Tags;

use App\Filters\Fields;
use App\Filters\FilterField;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * `tag:` and `highlighted:` filter fields for any list whose rows are Taggable records. The caller names the columns
 * that identify the row; `$type` is a Taggable (all rows one type) or the column that holds the type value.
 */
final class TagFilters
{
    /** @return list<FilterField> */
    public static function fields(string $idColumn, string $incidentColumn, Taggable|string $type, string|Expression|null $hiddenColumn = null): array
    {
        $uses = static function (Builder $q, bool $wanted, ?string $name) use ($idColumn, $incidentColumn, $type, $hiddenColumn): void {
            $sub = DB::table('tag_uses')
                ->join('tags', 'tags.id', '=', 'tag_uses.tag_id')
                ->whereNull('tag_uses.deleted_at')->whereNull('tags.deleted_at')
                ->whereColumn('tag_uses.taggable_id', $idColumn)
                ->where(static fn (QueryBuilder $w) => $w->whereNull('tags.incident_id')->orWhereColumn('tags.incident_id', $incidentColumn));
            $type instanceof Taggable
                ? $sub->where('tag_uses.taggable_type', $type->value)
                : $sub->whereColumn('tag_uses.taggable_type', $type);
            if ($hiddenColumn !== null) {
                $sub->where($hiddenColumn, false);
            }
            $name === null ? $sub->whereNotNull('tags.color') : $sub->where('tags.name', $name);
            $wanted ? $q->whereExists($sub) : $q->whereNotExists($sub);
        };

        return [
            new FilterField(
                'tag',
                static fn (string $v): ?string => preg_match('/^[a-z0-9:-]{1,50}$/', $lower = strtolower($v)) === 1 ? $lower : null,
                static fn (Builder $q, mixed $c, mixed $name) => $uses($q, true, is_string($name) ? $name : null),
                hint: 'key',
            ),
            new FilterField(
                'highlighted',
                static fn (string $v): ?bool => match (strtolower($v)) {
                    'yes', 'true' => true,
                    'no', 'false' => false,
                    default => null,
                },
                static fn (Builder $q, mixed $c, mixed $wanted) => $uses($q, $wanted === true, null),
                values: Fields::YES_NO,
            ),
        ];
    }
}
