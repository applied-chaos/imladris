<?php

declare(strict_types=1);

namespace App\Imports;

use App\Records\Record;
use Carbon\CarbonImmutable;

/**
 * One rollback of an Import together with the Imports that depend on it (ADR 0039); the Author is the Lead who confirmed it.
 *
 * @property string $incident_id
 * @property string $root_code
 * @property list<string> $import_codes in rollback order, newest first
 * @property CarbonImmutable $rolled_back_at
 */
final class ImportRollback extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'import_codes' => 'array',
            'rolled_back_at' => 'immutable_datetime',
        ];
    }
}
