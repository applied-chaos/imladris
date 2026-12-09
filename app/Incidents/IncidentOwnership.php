<?php

declare(strict_types=1);

namespace App\Incidents;

/**
 * Every table whose rows an Incident owns. The audit export reads it, and so does Purge's cascade: a table that holds
 * Incident data and is missing here is left out of both, so add new Incident-owned tables as they are created
 * (a test fails for any table with an `incident_id` column that is in neither list).
 */
final class IncidentOwnership
{
    /**
     * The tables that hold Incident data, which Purge's cascade must visit.
     *
     * @return list<OwnedTable>
     */
    public static function tables(): array
    {
        $evidenceItems = OwnedTable::direct('evidence_items');
        $observations = OwnedTable::direct('observations');
        $assertions = OwnedTable::direct('assertions');
        $actions = OwnedTable::direct('actions');
        $investigations = OwnedTable::direct('investigations');

        return [
            OwnedTable::direct('incidents', 'id'),
            OwnedTable::direct('role_grants'),
            $evidenceItems,
            OwnedTable::through('evidence_access_log', 'evidence_item_id', $evidenceItems),
            $observations,
            OwnedTable::through('observation_evidence', 'observation_id', $observations),
            OwnedTable::through('observation_entities', 'observation_id', $observations),
            $assertions,
            OwnedTable::through('assertion_revisions', 'record_id', $assertions),
            OwnedTable::through('assertion_links', 'assertion_id', $assertions),
            OwnedTable::through('assessments', 'assertion_id', $assertions),
            OwnedTable::through('reviews', 'assertion_id', $assertions),
            OwnedTable::direct('observation_retractions'),
            OwnedTable::direct('clock_skew_corrections'),
            $actions,
            OwnedTable::through('action_revisions', 'record_id', $actions),
            OwnedTable::through('action_targets', 'action_id', $actions),
            OwnedTable::through('action_observations', 'action_id', $actions),
            $investigations,
            OwnedTable::through('investigation_revisions', 'record_id', $investigations),
            OwnedTable::through('investigation_links', 'investigation_id', $investigations),
            OwnedTable::direct('open_questions'),
            OwnedTable::direct('published_reports'),
            OwnedTable::direct('vulnerability_instance_incidents'),
        ];
    }

    /**
     * Everything the audit export covers: the owned tables plus Agent Runs opened in the Incident, which hold no
     * Incident data (so Purge leaves them) but record which Agent acted.
     *
     * @return list<OwnedTable>
     */
    public static function audited(): array
    {
        return [...self::tables(), OwnedTable::direct('agent_runs')];
    }
}
