<?php

declare(strict_types=1);

namespace App\Categories;

use App\Records\Record;

/**
 * One entry of an Admin-managed list (ADR 0036): the Event list, or the list of one Observation kind. Not Incident data.
 *
 * @property CategorySubject $subject
 * @property string|null $kind
 * @property string $name
 * @property bool $retired
 */
final class Category extends Record
{
    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'subject' => CategorySubject::class, 'retired' => 'boolean'];
    }
}
