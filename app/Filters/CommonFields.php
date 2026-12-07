<?php

declare(strict_types=1);

namespace App\Filters;

use App\Categories\CategorySubject;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\ReviewState;
use App\Tags\Taggable;
use App\Tags\TagUse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** The fields every Incident list shares (ADR 0036): Tags, Category, Highlights, Review State and Author. */
final class CommonFields
{
    /** @return list<FilterField> */
    public static function for(Taggable $type, string $table, ?CategorySubject $category = null): array
    {
        return [
            self::tag($type, $table),
            self::category($table, $category),
            self::highlighted($type, $table),
            Fields::enum('state', ReviewState::class, "{$table}.review_state"),
            self::author($table),
        ];
    }

    /** `tag:a,b` matches a record carrying any of the named Tags. */
    public static function tag(Taggable $type, string $table): FilterField
    {
        return new FilterField(
            'tag',
            static function (string $v): ?array {
                $names = array_map(trim(...), explode(',', strtolower($v)));

                return in_array('', $names, true) ? null : $names;
            },
            static function (Builder $q, mixed $c, mixed $names) use ($type, $table): void {
                assert(is_array($names));
                $q->whereExists(self::tagged($type, $table)->whereIn('t.name', $names));
            },
            hint: 'key',
        );
    }

    /** A type without a Category list never matches `category:x` (no record can hold one). */
    public static function category(string $table, ?CategorySubject $subject): FilterField
    {
        return new FilterField(
            'category',
            static fn (string $v): string => strtolower($v),
            static function (Builder $q, mixed $c, mixed $name) use ($table, $subject): void {
                if ($subject === null) {
                    $q->whereRaw('false');

                    return;
                }
                $q->whereExists(DB::table('categories')->selectRaw('1')
                    ->whereColumn('categories.id', "{$table}.category_id")
                    ->where('subject', $subject->value)->where('name', $name)->whereNull('deleted_at'));
            },
            hint: 'initial-access',
        );
    }

    /** `highlighted:yes` is a record carrying a coloured Tag. */
    public static function highlighted(Taggable $type, string $table): FilterField
    {
        return new FilterField(
            'highlighted',
            static fn (string $v): ?bool => match (strtolower($v)) {
                'yes', 'true' => true,
                'no', 'false' => false,
                default => null,
            },
            static function (Builder $q, mixed $c, mixed $yes) use ($type, $table): void {
                $coloured = self::tagged($type, $table)->whereNotNull('t.color');
                $yes === true ? $q->whereExists($coloured) : $q->whereNotExists($coloured);
            },
            values: Fields::YES_NO,
        );
    }

    /** `author:name`, or `author:agent` for any Agent. */
    public static function author(string $table): FilterField
    {
        return new FilterField(
            'author',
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

    private static function tagged(Taggable $type, string $table): QueryBuilder
    {
        return TagUse::query()->toBase()->selectRaw('1')->join('tags as t', 't.id', '=', 'tag_uses.tag_id')
            ->whereColumn('tag_uses.taggable_id', "{$table}.id")->where('tag_uses.taggable_type', $type->value)
            ->whereNull('t.deleted_at');
    }
}
