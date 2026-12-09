<?php

declare(strict_types=1);

namespace App\Incidents;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Every table whose rows an Incident owns; the audit export and Purge's cascade read it, and a test fails for any table with an `incident_id` missing here. */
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
            OwnedTable::direct('redaction_reviews'),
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

    /**
     * The estate Entities the Incidents touch (an Observation links them, an Action targets them, a Vulnerability Instance or a Clock-skew
     * Correction names them, an Assertion has them as subject or object), the Entities they were merged into and the ones merged into them:
     * the export covers their Revisions because a merge or split changes what the Incident's records mean. Not owned, so Purge keeps them.
     *
     * @param  list<string>  $incidentIds
     */
    public static function touchedEntityIds(array $incidentIds): Builder
    {
        $observations = OwnedTable::direct('observations')->idsFor($incidentIds);
        $actions = OwnedTable::direct('actions')->idsFor($incidentIds);
        $assertions = OwnedTable::direct('assertions')->idsFor($incidentIds);
        $linked = DB::table('observation_entities')->select('entity_id')->whereIn('observation_id', $observations)
            ->union(DB::table('action_targets')->select('entity_id')->whereIn('action_id', $actions))
            ->union(DB::table('vulnerability_instances')->select('entity_id')->whereIn('id', DB::table('vulnerability_instance_incidents')->select('instance_id')->whereIn('incident_id', $incidentIds)))
            ->union(DB::table('clock_skew_corrections')->select('entity_id')->whereIn('incident_id', $incidentIds)->whereNotNull('entity_id'))
            ->union(DB::table('assertion_revisions')->selectRaw("(payload->'subject'->>'id')::uuid")->whereIn('record_id', $assertions))
            ->union(DB::table('assertion_revisions')->selectRaw("(payload->'object'->>'id')::uuid")->whereIn('record_id', $assertions));

        return DB::table('entities')->select('id')->whereIn('id', $linked)
            ->orWhereIn('merged_into', $linked)
            ->orWhereIn('id', DB::table('entities')->select('merged_into')->whereIn('id', $linked)->whereNotNull('merged_into'));
    }

    /**
     * The Vulnerabilities the Incidents hold an Instance of.
     *
     * @param  list<string>  $incidentIds
     */
    public static function touchedVulnerabilityIds(array $incidentIds): Builder
    {
        return DB::table('vulnerability_instances')->select('vulnerability_id')
            ->whereIn('id', DB::table('vulnerability_instance_incidents')->select('instance_id')->whereIn('incident_id', $incidentIds));
    }

    /**
     * The Agents granted a Role on, or running in, the Incidents (revoked grants count), whose creation and token issue and revoke the export shows.
     *
     * @param  list<string>  $incidentIds
     */
    public static function actingAgentIds(array $incidentIds): Builder
    {
        return DB::table('role_grants')->select('principal_id')->whereIn('incident_id', $incidentIds)
            ->union(DB::table('agent_runs')->select('agent_id')->whereIn('incident_id', $incidentIds));
    }
}
