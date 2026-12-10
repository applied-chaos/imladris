<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The table an `audit_log` row is about; the value is the table name stored in `entity_type`. */
#[TypeScript]
enum AuditEntity: string
{
    case Incidents = 'incidents';
    case RoleGrants = 'role_grants';
    case EvidenceItems = 'evidence_items';
    case EvidenceObjects = 'evidence_objects';
    case EvidenceAccessLog = 'evidence_access_log';
    case Observations = 'observations';
    case ObservationRetractions = 'observation_retractions';
    case ClockSkewCorrections = 'clock_skew_corrections';
    case RedactionReviews = 'redaction_reviews';
    case Assertions = 'assertions';
    case Assessments = 'assessments';
    case Reviews = 'reviews';
    case Actions = 'actions';
    case Investigations = 'investigations';
    case InvestigationLinks = 'investigation_links';
    case OpenQuestions = 'open_questions';
    case PublishedReports = 'published_reports';
    case VulnerabilityInstanceIncidents = 'vulnerability_instance_incidents';
    case VulnerabilityInstances = 'vulnerability_instances';
    case Vulnerabilities = 'vulnerabilities';
    case Entities = 'entities';
    case AgentRuns = 'agent_runs';
    case AllowlistEntries = 'allowlist_entries';
    case Purges = 'purges';
    case Principals = 'principals';
}
