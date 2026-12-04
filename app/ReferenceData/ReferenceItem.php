<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Records\Record;

/**
 * A fact that holds in every Incident (ADR 0001), so it has no Incident. `details` holds the per-kind attributes.
 *
 * @property RefKind $kind
 * @property string $code
 * @property string $natural_key
 * @property string|null $external_id
 * @property string|null $stix_id
 * @property string $name
 * @property string $description
 * @property array<string, mixed> $details
 */
final class ReferenceItem extends Record
{
    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'kind' => RefKind::class, 'details' => 'array'];
    }

    public static function naturalKey(string $name, ?string $externalId): string
    {
        return $externalId ?? mb_strtolower($name);
    }
}
