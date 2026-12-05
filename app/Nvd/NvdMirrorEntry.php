<?php

declare(strict_types=1);

namespace App\Nvd;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One CVE in the local NVD Mirror: a cache of a public source, not a Record.
 *
 * @property string $cve_id
 * @property CarbonImmutable $last_modified
 * @property string $vuln_status
 * @property CarbonImmutable|null $published
 * @property array<string, mixed> $data
 */
final class NvdMirrorEntry extends Model
{
    protected $table = 'nvd_mirror';

    protected $primaryKey = 'cve_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_modified' => 'immutable_datetime', 'published' => 'immutable_datetime', 'data' => 'array'];
    }

    public function rejected(): bool
    {
        return strcasecmp($this->vuln_status, 'Rejected') === 0;
    }
}
