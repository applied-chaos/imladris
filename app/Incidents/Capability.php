<?php

declare(strict_types=1);

namespace App\Incidents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One thing a route may require on an Incident. Add a case here, then list it under the Roles that hold it in `CapabilityMatrix`. */
#[TypeScript]
enum Capability: string
{
    case IncidentView = 'incident.view';
    case IncidentCreate = 'incident.create';
    case RoleGrant = 'role.grant';
    case EvidenceRead = 'evidence.read';
    case EvidenceReadDerived = 'evidence.read_derived';
    case EvidenceRegister = 'evidence.register';
    case EvidenceReadRestricted = 'evidence.read_restricted';
    case ObservationRead = 'observation.read';
    case ObservationSubmit = 'observation.submit';
    case ObservationRetract = 'observation.retract';
    case ClockSkewManage = 'clock_skew.manage';
    case AssertionRead = 'assertion.read';
    case AssertionPropose = 'assertion.propose';
    case AssertionReview = 'assertion.review';
    case EntityRead = 'entity.read';
    case EntityRegister = 'entity.register';
    case EntityManage = 'entity.manage';
    case ActionRead = 'action.read';
    case ActionRecord = 'action.record';
    case VulnerabilityRead = 'vulnerability.read';
    case VulnerabilityRecord = 'vulnerability.record';
    case VulnerabilityManage = 'vulnerability.manage';
    case TimelineRead = 'timeline.read';
    case ReportRead = 'report.read';
    case ReportPublish = 'report.publish';
    case RunRecord = 'run.record';
    case InvestigationRead = 'investigation.read';
    case InvestigationManage = 'investigation.manage';
}
