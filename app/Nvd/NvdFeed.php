<?php

declare(strict_types=1);

namespace App\Nvd;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What the Mirror last loaded from one feed; written in the transaction that loads it, so it is never ahead of the rows.
 *
 * @property string $name
 * @property string $sha256
 * @property CarbonImmutable|null $last_modified
 * @property int $cve_count
 * @property CarbonImmutable $fetched_at
 */
final class NvdFeed extends Model
{
    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_modified' => 'immutable_datetime', 'fetched_at' => 'immutable_datetime'];
    }
}
