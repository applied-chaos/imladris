<?php

declare(strict_types=1);

namespace App\Tags;

use App\Records\Record;

/**
 * null incident_id means system-wide.
 *
 * @property string|null $incident_id
 * @property string $name
 * @property TagColour|null $color
 * @property bool $exportable
 */
final class Tag extends Record
{
    /** The built-in system-wide `key` Tag, seeded by the migration. */
    public const string KEY_ID = '0198a4e0-0000-7000-8000-00000000a5a1';

    protected $table = 'tags';

    protected function auditIncidentId(): ?string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'color' => TagColour::class, 'exportable' => 'boolean'];
    }

    public function scope(): TagScope
    {
        return $this->incident_id === null ? TagScope::System : TagScope::Incident;
    }
}
