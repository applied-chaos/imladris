<?php

declare(strict_types=1);

namespace App\Search;

use App\Data\SearchHitData;
use Illuminate\Support\Str;

/** A result with the integer score it sorts on (higher first); ties break on kind, then reference number. */
final readonly class Ranked
{
    public function __construct(public SearchHitData $hit, public int $score) {}

    /** @return array{int, int, int} score, kind order, reference number */
    public function key(): array
    {
        return [$this->score, $this->hit->kind->order(), (int) Str::afterLast($this->hit->reference, '-')];
    }

    /**
     * Orders keys best first: a higher score sorts earlier, then the lower kind order, then the lower number.
     *
     * @param  array{int, int, int}  $a
     * @param  array{int, int, int}  $b
     */
    public static function compare(array $a, array $b): int
    {
        return $b[0] <=> $a[0] ?: $a[1] <=> $b[1] ?: $a[2] <=> $b[2];
    }
}
