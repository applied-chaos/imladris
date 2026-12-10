<?php

declare(strict_types=1);

namespace App\Http\Api;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;

/** Cursor pagination for every list endpoint: `?limit=` (1 to 200, default 50) and `?cursor=` in, `{data, next_cursor}` out. */
final class CursorPage
{
    public const int DEFAULT_LIMIT = 50;

    public const int MAX_LIMIT = 200;

    /**
     * The query must be ordered by a unique key (add `id` as the last `orderBy`) so pages never skip or repeat a row.
     *
     * @template TModel of Model
     * @template TItem
     *
     * @param  EloquentBuilder<TModel>  $query
     * @param  Closure(TModel): TItem  $map
     * @return array{data: list<TItem>, next_cursor: string|null}
     */
    public static function of(EloquentBuilder $query, Request $request, Closure $map): array
    {
        $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT], 'cursor' => ['sometimes', 'string']]);
        $cursor = $request->query('cursor');
        if (is_string($cursor) && Cursor::fromEncoded($cursor) === null) {
            throw new ApiException(422, 'cursor.invalid', 'The cursor is not valid; start again without it.', ['cursor' => ['The cursor is not valid.']]);
        }

        $page = $query->cursorPaginate($request->integer('limit', self::DEFAULT_LIMIT));

        return [
            'data' => array_values(array_map($map, $page->items())),
            'next_cursor' => $page->nextCursor()?->encode(),
        ];
    }
}
