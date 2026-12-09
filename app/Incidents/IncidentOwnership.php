<?php

declare(strict_types=1);

namespace App\Incidents;

/**
 * Every table whose rows an Incident owns. The audit export reads it, and so does Purge's cascade: a table that holds
 * Incident data and is missing here is left out of both, so add new Incident-owned tables as they are created
 * (a test fails for any table with an `incident_id` column that is neither listed here nor exempt in that test).
 */
final class IncidentOwnership
{
    /** @return list<OwnedTable> */
    public static function tables(): array
    {
        $evidenceItems = OwnedTable::direct('evidence_items');

        return [
            OwnedTable::direct('incidents', 'id'),
            OwnedTable::direct('role_grants'),
            $evidenceItems,
            OwnedTable::through('evidence_access_log', 'evidence_item_id', $evidenceItems),
        ];
    }
}
