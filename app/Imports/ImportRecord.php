<?php

declare(strict_types=1);

namespace App\Imports;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What one bundle record became: `record_id` is polymorphic (no foreign key). Only `created` records are rolled back;
 * `added` holds ids of Citations a `matched` Finding gained from this Import, which a rollback withdraws.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $import_id
 * @property RecordType $record_type
 * @property string $record_id
 * @property string $code
 * @property string $local_id
 * @property Outcome $outcome
 * @property list<string> $warnings
 * @property list<string> $added
 * @property int $position
 */
final class ImportRecord extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['record_type' => RecordType::class, 'outcome' => Outcome::class, 'warnings' => 'array', 'added' => 'array', 'position' => 'integer'];
    }
}
