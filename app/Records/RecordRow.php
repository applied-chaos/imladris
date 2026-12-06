<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Database\Eloquent\Model;

/** Query-only shell over the `records` union of `Listing`; it is never saved. */
final class RecordRow extends Model
{
    protected $table = 'records';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    public function text(string $column): string
    {
        $value = $this->getAttribute($column);

        return is_string($value) ? $value : '';
    }
}
