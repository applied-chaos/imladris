<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Models\Principal;

final readonly class MergePreview
{
    /**
     * @param  list<FieldComparison>  $fields
     * @param  list<MergeMove>  $moves
     * @param  list<array{code: string, author: Principal}>  $proposed
     */
    public function __construct(public array $fields, public array $moves, public array $proposed) {}
}
