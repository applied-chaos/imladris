<?php

declare(strict_types=1);

namespace App\Web;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** One page of a list page: `?offset=` from the request, a fixed page size; an offset past the end moves to the last page. */
final readonly class Paging
{
    public const int SIZE = 50;

    public function __construct(public int $offset = 0, public int $limit = self::SIZE) {}

    public static function from(Request $request, int $limit = self::SIZE): self
    {
        return new self(max(0, $request->integer('offset')), $limit);
    }

    /** The offset to show for `$total` rows. */
    public function offsetFor(int $total): int
    {
        if ($this->offset < $total) {
            return $this->offset;
        }

        return $total === 0 ? 0 : intdiv($total - 1, $this->limit) * $this->limit;
    }

    /**
     * @template T
     *
     * @param  list<T>  $rows
     * @return array{rows: list<T>, total: int, offset: int}
     */
    public function slice(array $rows): array
    {
        $total = count($rows);
        $offset = $this->offsetFor($total);

        return ['rows' => array_slice($rows, $offset, $this->limit), 'total' => $total, 'offset' => $offset];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  ordered
     * @return array{rows: list<TModel>, total: int, offset: int}
     */
    public function query(Builder $query): array
    {
        $total = (clone $query)->count();
        $offset = $this->offsetFor($total);

        return ['rows' => array_values($query->offset($offset)->limit($this->limit)->get()->all()), 'total' => $total, 'offset' => $offset];
    }
}
