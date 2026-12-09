<?php

declare(strict_types=1);

namespace App\Records;

use App\Evidence\EvidenceItem;
use App\Evidence\Sensitivity;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;

/**
 * Which Incidents' audit content an exporter gets. Free text anywhere in an Incident may quote its Restricted Evidence, so without
 * `evidence.read_restricted` there an exporter gets references only for every row of an Incident that holds any.
 */
final class AuditContent
{
    /**
     * @param  list<string>  $incidentReferences
     * @return array<string, true> the references whose content is withheld
     */
    public static function withheld(Principal $exporter, array $incidentReferences): array
    {
        $standing = Standing::of($exporter);
        $withheld = [];
        foreach (array_unique($incidentReferences) as $reference) {
            $incident = Incident::findByIdOrReference($reference);
            if ($incident === null) {
                continue;
            }
            $restricted = EvidenceItem::query()->where('incident_id', $incident->id)->where('sensitivity', Sensitivity::Restricted->value)->exists();
            if ($restricted && ! $standing->can(Capability::EvidenceReadRestricted, $incident)) {
                $withheld[$incident->reference] = true;
            }
        }

        return $withheld;
    }

    /**
     * Ids, references, versions and times only.
     *
     * @param  array<string, mixed>|null  $columns
     * @return array<string, mixed>|null
     */
    public static function referencesOnly(?array $columns): ?array
    {
        if ($columns === null) {
            return null;
        }

        return array_filter($columns, static fn (string $key): bool => preg_match('/^(id|version|number|reference|reference_number)$|_(id|ids|at)$/', $key) === 1, ARRAY_FILTER_USE_KEY);
    }
}
