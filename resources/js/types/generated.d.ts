declare namespace App {
namespace Accounts {
export type AvatarChoice = 'provider' | 'upload' | 'none';
export type AvatarSource = 'provider' | 'upload';
}
namespace Actions {
export type ActionPurpose = 'containment' | 'remediation' | 'investigation' | 'other';
export type ActionStatus = 'planned' | 'attempted' | 'completed' | 'verified' | 'failed' | 'cancelled';
}
namespace Agents {
export type AgentScope = 'agent:read' | 'agent:write';
export type RunClosure = 'explicit' | 'idle';
}
namespace Assertions {
export type AssertionRefusal = 'assertion.withdrawn' | 'assertion.not_proposer' | 'assertion.not_author' | 'assertion.link_cycle' | 'assertion.unsupported' | 'assertion.agent_cannot_review';
export type AssertionType = 'initial_access' | 'execution' | 'persistence' | 'privilege_escalation' | 'credential_access' | 'lateral_movement' | 'discovery' | 'collection' | 'exfiltration' | 'command_and_control' | 'impact' | 'attribution' | 'entity_state' | 'vulnerability_state' | 'other';
export type AssessmentMethod = 'analyst' | 'model' | 'heuristic';
export type Confidence = 'unknown' | 'low' | 'medium' | 'high';
export type LinkRelation = 'supports' | 'contradicts';
export type LinkTargetKind = 'observation' | 'assertion';
export type SubjectKind = 'entity' | 'vulnerability_instance';
}
namespace Auth {
namespace Allowlist {
export type AllowlistKind = 'email' | 'username';
export type AllowlistSource = 'settings' | 'environment';
}
}
namespace Data {
export type AccountData = {
username: string,
display_name: string,
provider_name: string,
preferred_name: string | null,
avatar_choice: App.Accounts.AvatarChoice,
avatar_url: string | null,
provider_avatar_url: string | null,
upload_avatar_url: string | null,
identities: App.Data.AccountIdentityData[],
};
export type AccountIdentityData = {
provider: string,
username: string,
};
export type ActionData = {
id: string,
reference: string,
incident_id: string,
incident_reference: string,
summary: string,
actor: string,
purpose: App.Actions.ActionPurpose,
status: App.Actions.ActionStatus,
next_statuses: App.Actions.ActionStatus[],
outcome: string | null,
occurred_earliest: string | null,
occurred_latest: string | null,
source_timestamp: string | null,
targets: App.Data.ActionTargetData[],
supporting: App.Data.ObservationData[],
verification_unsupported: boolean,
revision_id: string,
revision_number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
created_at: string,
};
export type ActionPage = {
data: App.Data.ActionData[],
next_cursor: string | null,
};
export type ActionRevisionData = {
id: string,
number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
summary: string,
actor: string,
purpose: App.Actions.ActionPurpose,
status: App.Actions.ActionStatus,
outcome: string | null,
occurred_earliest: string | null,
occurred_latest: string | null,
source_timestamp: string | null,
targets: string[],
supporting: string[],
};
export type ActionRevisionPage = {
data: App.Data.ActionRevisionData[],
next_cursor: string | null,
};
export type ActionTargetData = {
id: string,
reference: string,
name: string,
kind: App.Entities.EntityKind,
};
export type AgentData = {
id: string,
username: string,
display_name: string,
active_tokens: number,
open_runs: number,
created_at: string,
default_track: App.Timeline.Track | null,
};
export type AgentPage = {
data: App.Data.AgentData[],
next_cursor: string | null,
};
export type AgentRunData = {
id: string,
reference: string,
agent_id: string,
agent: string,
incident_id: string | null,
incident_reference: string | null,
model: string,
tools: string[],
purpose: string,
opened_at: string,
last_activity_at: string,
closed_at: string | null,
close_reason: App.Agents.RunClosure | null,
};
export type AgentRunPage = {
data: App.Data.AgentRunData[],
next_cursor: string | null,
};
export type AgentTokenData = {
id: string,
name: string,
scopes: App.Agents.AgentScope[],
revoked: boolean,
expires_at: string | null,
created_at: string,
};
export type AgentTokenPage = {
data: App.Data.AgentTokenData[],
next_cursor: string | null,
};
export type AllowlistData = {
entries: App.Data.AllowlistEntryData[],
primary: string | null,
providers: string[],
};
export type AllowlistEntryData = {
id: string | null,
reference: string | null,
kind: App.Auth.Allowlist.AllowlistKind,
provider: string | null,
value: string,
is_admin: boolean,
source: App.Auth.Allowlist.AllowlistSource,
version: number | null,
added_by: string | null,
added_at: string | null,
};
export type AssertionData = {
id: string,
reference: string,
incident_id: string,
incident_reference: string,
proposed_by: string,
hypothesis: boolean,
is_current: boolean,
revision: App.Data.AssertionRevisionData,
assessment: App.Data.AssessmentData | null,
assessments: App.Data.AssessmentData[],
current_assessments: App.Data.AssessmentData[],
disposition: App.Reviews.Disposition,
review_status: App.Reviews.ReviewStatus,
review: App.Data.ReviewData | null,
support_changes: App.Data.SupportChangeData[],
independent_support: App.Data.IndependentSupportData,
created_at: string,
};
export type AssertionDetailData = {
incident: App.Data.IncidentData,
assertion: App.Data.AssertionData,
revisions: App.Data.AssertionRevisionData[],
as_of: string | null,
};
export type AssertionEntityData = {
kind: App.Assertions.SubjectKind,
id: string,
reference: string,
name: string,
};
export type AssertionLinkData = {
relation: App.Assertions.LinkRelation,
kind: App.Assertions.LinkTargetKind,
target_id: string,
target_reference: string,
revision_id: string | null,
revision_number: number | null,
target_is_current: boolean | null,
target_type: App.Assertions.AssertionType | null,
summary: string | null,
content_withheld: boolean,
};
export type AssertionPage = {
data: App.Data.AssertionData[],
next_cursor: string | null,
};
export type AssertionRevisionData = {
id: string,
number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
type: App.Assertions.AssertionType,
type_schema_version: number,
statement: string,
details: Record<string, any> | null,
subject: App.Data.AssertionEntityData | null,
object: App.Data.AssertionEntityData | null,
occurred: App.Data.AssertionTimeData,
mitre_techniques: App.Data.MitreTechniqueData[],
withdrawn: boolean,
links: App.Data.AssertionLinkData[],
};
export type AssertionRevisionPage = {
data: App.Data.AssertionRevisionData[],
next_cursor: string | null,
};
export type AssertionTimeData = {
earliest: string | null,
latest: string | null,
};
export type AssertionsListData = {
incident: App.Data.IncidentData,
items: App.Data.AssertionData[],
truncated: boolean,
type: App.Assertions.AssertionType | null,
};
export type AssessmentData = {
id: string,
revision_id: string,
revision_number: number,
confidence: App.Assertions.Confidence,
rationale: string,
method: App.Assertions.AssessmentMethod,
assessed_by: string,
agent_run_id: string | null,
recorded_at: string,
};
export type AssessmentResult = {
assessment: App.Data.AssessmentData,
assertion: App.Data.AssertionData,
};
export type AuditEntryData = {
sequence: number,
incident_reference: string | null,
occurred_at: string,
author_id: string | null,
author: string | null,
entity_type: App.Records.AuditEntity,
entity_id: string,
action: App.Records.AuditAction,
before: Record<string, unknown> | null,
after: Record<string, unknown> | null,
content_withheld: boolean,
};
export type AuditExportPage = {
data: App.Data.AuditEntryData[],
next_cursor: string | null,
};
export type BriefingData = {
generated_at: string,
as_of: string | null,
incident: App.Data.BriefingIncidentData,
investigation: App.Data.InvestigationData,
entities: App.Data.EntityData[],
open_questions: App.Data.OpenQuestionData[],
runs: App.Data.AgentRunData[],
assertions: App.Data.AssertionData[],
coverage: App.Data.AssertionData[],
support: App.Data.BriefingSupportData[],
pending_review: App.Data.BriefingPendingReviewData[],
actions: App.Data.ActionData[],
timeline: App.Data.BriefingTimelineData,
history: App.Data.InvestigationRevisionData[],
};
export type BriefingIncidentData = {
id: string,
reference: string,
title: string,
summary: string | null,
};
export type BriefingPendingReviewData = {
assertion: string,
disposition: App.Reviews.Disposition,
review_status: App.Reviews.ReviewStatus,
};
export type BriefingSupportData = {
assertion: string,
observations: string[],
evidence: string[],
withheld_evidence: number,
};
export type BriefingTimelineData = {
items: App.Data.TimelineItemData[],
next_cursor: string | null,
};
export type BulkEntityResponse = {
results: App.Data.BulkEntityResult[],
created: number,
existing: number,
failed: number,
};
export type BulkEntityResult = {
index: number,
status: App.Entities.ImportStatus,
entity: App.Data.EntityData | null,
matches: App.Data.EntityMatchData[],
errors: Record<string, string[]>,
};
export type BulkObservationResponse = {
results: App.Data.ObservationResult[],
created: number,
duplicates: number,
failed: number,
};
export type ClockSkewCorrectionData = {
id: string,
reference: string,
version: number,
incident_reference: string,
source: string,
source_name: string,
offset_seconds: number,
valid_from: string,
valid_until: string,
rationale: string,
agent_run_id: string | null,
recorded_by: string | null,
recorded_at: string,
};
export type ClockSkewCorrectionPage = {
data: App.Data.ClockSkewCorrectionData[],
next_cursor: string | null,
};
export type CvssData = {
version: App.Vulnerabilities.CvssVersion,
vector: string,
metrics: Record<string, string>,
base_score: number,
severity: App.Vulnerabilities.CvssSeverity,
};
export type EntityClashData = {
message: string,
matches: App.Data.EntityMatchData[],
code: string,
};
export type EntityData = {
id: string,
reference: string,
kind: App.Entities.EntityKind,
name: string,
description: string | null,
identifiers: App.Data.EntityIdentifierData[],
revision_id: string,
revision_number: number,
recorded_at: string,
recorded_by: string,
reason: string | null,
created_at: string,
merged_into: string | null,
};
export type EntityIdentifierData = {
namespace: App.Entities.IdentifierNamespace,
value: string,
valid_from: string | null,
valid_to: string | null,
source: string,
};
export type EntityMatchData = {
requested: App.Data.EntityIdentifierData,
existing: App.Data.EntityIdentifierData,
entity: App.Data.EntityData,
};
export type EntityPage = {
data: App.Data.EntityData[],
next_cursor: string | null,
};
export type EntityRefData = {
id: string,
reference: string,
name: string,
kind: App.Entities.EntityKind,
};
export type EntityRevisionData = {
id: string,
number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
kind: App.Entities.EntityKind,
name: string,
description: string | null,
identifiers: App.Data.EntityIdentifierData[],
};
export type EntityRevisionPage = {
data: App.Data.EntityRevisionData[],
next_cursor: string | null,
};
export type ErrorData = {
message: string,
code: string,
errors: Record<string, string[]> | null,
};
export type EstateAssertionData = {
id: string,
reference: string,
incident: string,
value: App.Estate.StateValue,
disposition: App.Reviews.Disposition,
review_status: App.Reviews.ReviewStatus,
revision_id: string,
recorded_at: string,
recorded_by: string,
reviewed_at: string | null,
reviewed_by: string | null,
};
export type EstatePage = {
data: App.Data.EstateRowData[],
next_cursor: string | null,
};
export type EstateRowData = {
entity: App.Data.EntityData,
states: App.Data.EstateStateData[],
vulnerabilities: App.Data.EstateVulnerabilityData,
};
export type EstateStateData = {
dimension: App.Estate.StateDimension,
value: App.Estate.StateValue,
current: App.Data.EstateAssertionData | null,
pending: App.Data.EstateAssertionData[],
conflicts: App.Data.EstateAssertionData[],
};
export type EstateVulnerabilityData = {
instances: number,
exposed: number,
exploitation_suspected: number,
exploitation_confirmed: number,
remediated: number,
verified: number,
pending: number,
};
export type EvidenceDetailData = {
incident: App.Data.IncidentData,
item: App.Data.EvidenceItemData,
};
export type EvidenceItemData = {
id: string,
reference: string,
incident_id: string,
incident_reference: string,
source: string,
original_path: string | null,
collector: string | null,
acquired_at: string,
claimed_sha256: string | null,
claimed_size: number,
source_uri: string | null,
state: App.Evidence.EvidenceState,
failure: string | null,
found_sha256: string | null,
found_size: number | null,
stored_sha256: string | null,
stored_size: number | null,
verified_at: string | null,
registered_by: string,
registered_at: string,
shared_with: string[],
sensitivity: App.Evidence.Sensitivity,
derived_from: string | null,
content_readable: boolean,
agent_run_id: string | null,
metadata_withheld: boolean,
default_track: App.Timeline.Track | null,
};
export type EvidenceListData = {
incident: App.Data.IncidentData,
items: App.Data.EvidenceItemData[],
truncated: boolean,
};
export type EvidencePage = {
data: App.Data.EvidenceItemData[],
next_cursor: string | null,
};
export type EvidenceUploadData = {
item: App.Data.EvidenceItemData,
upload: App.Data.UploadPlanData,
};
export type HealthChecks = {
database: App.Health.CheckStatus,
valkey: App.Health.CheckStatus,
queue: App.Health.CheckStatus,
};
export type HealthReport = {
status: App.Health.CheckStatus,
checks: App.Data.HealthChecks,
};
export type HomeIncidentData = {
reference: string,
title: string,
roles: App.Incidents.Role[],
review: number | null,
open_investigations: number | null,
};
export type IncidentData = {
id: string,
reference: string,
parent_id: string | null,
parent_reference: string | null,
title: string,
summary: string | null,
version: number,
purged: boolean,
created_at: string,
roles: App.Incidents.Role[],
capabilities: App.Incidents.Capability[],
};
export type IncidentNavigationData = {
reference: string,
title: string,
capabilities: App.Incidents.Capability[],
counts: App.Data.SectionCountsData,
};
export type IncidentPage = {
data: App.Data.IncidentData[],
next_cursor: string | null,
};
export type IncidentWorkspaceData = {
incidents: App.Data.IncidentData[],
selected: App.Data.IncidentData | null,
grants: App.Data.RoleGrantData[],
can_create_top_level: boolean,
};
export type IndependentSupportData = {
evidence_objects: number,
supporting_observations: number,
single_source: boolean,
};
export type InvestigationBriefingPageData = {
incident: App.Data.IncidentData,
briefing: App.Data.BriefingData,
};
export type InvestigationData = {
id: string,
reference: string,
incident_id: string,
incident_reference: string,
question: string,
status: App.Investigations.InvestigationStatus,
next_statuses: App.Investigations.InvestigationStatus[],
entities: App.Data.InvestigationEntityData[],
window_from: string | null,
window_until: string | null,
conclusion: string | null,
open_question_count: number,
run_count: number,
assertion_count: number,
revision_id: string,
revision_number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
created_at: string,
};
export type InvestigationEntityData = {
id: string,
reference: string,
name: string,
kind: App.Entities.EntityKind,
};
export type InvestigationLinkData = {
id: string,
kind: App.Investigations.InvestigationLinkKind,
agent_run_id: string | null,
assertion_id: string | null,
linked_by: string,
created_at: string,
};
export type InvestigationListData = {
incident: App.Data.IncidentData,
items: App.Data.InvestigationData[],
truncated: boolean,
status: App.Investigations.InvestigationStatus | null,
};
export type InvestigationPage = {
data: App.Data.InvestigationData[],
next_cursor: string | null,
};
export type InvestigationRevisionData = {
id: string,
number: number,
recorded_at: string,
recorded_by: string,
agent_run_id: string | null,
reason: string | null,
question: string,
status: App.Investigations.InvestigationStatus,
entities: string[],
window_from: string | null,
window_until: string | null,
conclusion: string | null,
};
export type InvestigationRevisionPage = {
data: App.Data.InvestigationRevisionData[],
next_cursor: string | null,
};
export type IssuedAgentToken = {
token: string,
details: App.Data.AgentTokenData,
};
export type MitreTechniqueData = {
id: string,
name: string | null,
};
export type ObservationCitationData = {
evidence_item_id: string,
evidence_reference: string,
reference: string,
};
export type ObservationData = {
id: string,
reference: string,
incident_id: string,
incident_reference: string,
kind: App.Observations.ObservationKind,
class_uid: number | null,
class_name: string | null,
category_name: string | null,
class_deprecated: boolean,
ocsf_version: string | null,
summary: string | null,
content_withheld: boolean,
purged: boolean,
event: Record<string, any> | null,
source_fields: Record<string, any> | null,
time: App.Data.ObservationTimeData,
evidence: App.Data.ObservationCitationData[],
method: App.Observations.ExtractionMethod,
tool: string,
tool_version: string | null,
agent_run_id: string | null,
submitted_by: string,
track: App.Timeline.Track,
entities: App.Data.ObservationEntityData[],
retraction: App.Data.RetractionData | null,
};
export type ObservationEntityData = {
id: string,
reference: string,
name: string,
role: string | null,
};
export type ObservationIssueData = {
pointer: string,
message: string,
};
export type ObservationPage = {
data: App.Data.ObservationData[],
next_cursor: string | null,
};
export type ObservationResult = {
index: number,
status: App.Observations.SubmitStatus,
observation: App.Data.ObservationData | null,
warnings: App.Data.ObservationIssueData[],
errors: Record<string, string[]>,
};
export type ObservationTimeData = {
earliest: string | null,
latest: string | null,
source_timestamp: string | null,
source_timezone: string | null,
timezone_assumed: boolean | null,
recorded_at: string | null,
discovered_at: string | null,
imported_at: string,
effective_earliest: string | null,
effective_latest: string | null,
skew: App.Data.SkewMarkerData | null,
};
export type OpenQuestionData = {
id: string,
reference: string,
investigation_id: string,
question: string,
status: App.Investigations.OpenQuestionStatus,
answer: string | null,
raised_by: string,
raised_in_run: string | null,
version: number,
created_at: string,
updated_at: string,
};
export type PrincipalData = {
id: string,
username: string,
display_name: string,
is_admin: boolean,
kind: App.Models.PrincipalKind,
avatar_url: string | null,
};
export type PublishedReportData = {
id: string,
reference: string,
incident_reference: string,
as_of: string,
published_by: string,
published_at: string,
digest: string,
markdown_digest: string,
report: App.Data.ReportData,
markdown: string,
};
export type PublishedReportPage = {
data: App.Data.PublishedReportSummaryData[],
next_cursor: string | null,
};
export type PublishedReportPageData = {
incident: App.Data.IncidentData,
report: App.Data.PublishedReportData,
};
export type PublishedReportSummaryData = {
id: string,
reference: string,
as_of: string,
published_by: string,
published_at: string,
digest: string,
conclusions: number,
limitations: number,
};
export type PurgeData = {
id: string,
reference: string,
subject: App.Purges.PurgeSubject,
subject_reference: string,
incident_reference: string,
reason: string,
requested_by: string,
requested_at: string,
complete: boolean,
completed_at: string | null,
last_error: string | null,
purged_records: number,
};
export type PurgePage = {
data: App.Data.PurgeData[],
next_cursor: string | null,
};
export type RedactionReviewData = {
id: string,
version: number,
incident_reference: string,
subject_type: App.Redactions.RedactionSubject,
subject_id: string,
subject_reference: string,
purged_reference: string,
opened_at: string,
cleared_at: string | null,
cleared_by: string | null,
note: string | null,
};
export type RedactionReviewPage = {
data: App.Data.RedactionReviewData[],
next_cursor: string | null,
};
export type ReportConclusionData = {
reference: string,
type: App.Assertions.AssertionType,
statement: string,
revision: number,
occurred: App.Data.AssertionTimeData,
subject: App.Data.AssertionEntityData | null,
object: App.Data.AssertionEntityData | null,
mitre_techniques: App.Data.MitreTechniqueData[],
confidence: App.Assertions.Confidence | null,
review_status: App.Reviews.ReviewStatus,
reviewed_by: string | null,
reviewed_at: string | null,
independent_support: App.Data.IndependentSupportData,
observations: string[],
evidence: string[],
restricted_evidence: number,
};
export type ReportCountsData = {
accepted: number,
disputed: number,
proposed: number,
refuted: number,
superseded: number,
withdrawn: number,
stale: number,
};
export type ReportData = {
incident: App.Data.ReportIncidentData,
as_of: string,
counts: App.Data.ReportCountsData,
conclusions: App.Data.ReportConclusionData[],
vulnerabilities: App.Data.ReportVulnerabilityData[],
limitations: App.Data.ReportLimitationData[],
};
export type ReportIncidentData = {
reference: string,
title: string,
};
export type ReportLimitationData = {
kind: App.Reports.ReportLimitationKind,
assertion: string,
statement: string,
detail: string,
};
export type ReportPageData = {
incident: App.Data.IncidentData,
view: App.Data.ReportView,
as_of: string | null,
published: App.Data.PublishedReportSummaryData[],
};
export type ReportView = {
report: App.Data.ReportData,
markdown: string,
digest: string,
markdown_digest: string,
};
export type ReportVulnerabilityData = {
instance: string,
name: string,
readings: App.Data.ReportVulnerabilityReadingData[],
};
export type ReportVulnerabilityReadingData = {
dimension: App.Vulnerabilities.VulnerabilityDimension,
value: App.Estate.StateValue,
assertion: string,
};
export type RetractionData = {
id: string,
observation_id: string,
observation: string,
reason: string,
replaced_by_id: string | null,
replaced_by: string | null,
retracted_by: string,
retracted_at: string,
};
export type ReverbClientData = {
key: string,
host: string,
port: number,
scheme: string,
};
export type ReviewData = {
id: string,
revision_id: string,
revision_number: number,
decision: App.Reviews.ReviewDecision,
rationale: string,
reviewed_by: string,
superseded_by: string | null,
recorded_at: string,
};
export type ReviewPage = {
data: App.Data.ReviewData[],
next_cursor: string | null,
};
export type ReviewQueueData = {
incident: App.Data.IncidentData,
items: App.Data.AssertionData[],
truncated: boolean,
redactions: App.Data.RedactionReviewData[],
};
export type ReviewResult = {
review: App.Data.ReviewData,
assertion: App.Data.AssertionData,
};
export type RoleGrantData = {
id: string,
reference: string,
version: number,
incident_id: string,
incident_reference: string,
principal_id: string,
username: string,
display_name: string,
role: App.Incidents.Role,
inherited: boolean,
granted_by: string | null,
granted_at: string,
};
export type RoleGrantPage = {
data: App.Data.RoleGrantData[],
next_cursor: string | null,
};
export type SearchHitData = {
kind: App.Search.SearchKind,
id: string,
reference: string,
incident_reference: string | null,
title: string | null,
content_withheld: boolean,
matched: App.Search.SearchMatch,
type: string | null,
type_label: string | null,
time: App.Data.TimelineTimeData | null,
confidence: App.Assertions.Confidence | null,
disposition: App.Reviews.Disposition | null,
review_status: App.Reviews.ReviewStatus | null,
status: App.Actions.ActionStatus | null,
retracted: boolean,
};
export type SearchPage = {
data: App.Data.SearchHitData[],
next_cursor: string | null,
};
export type SearchPageData = {
query: App.Data.SearchQueryData,
results: App.Data.SearchPage | null,
};
export type SearchQueryData = {
q: string,
namespace: string,
identifier: string,
at: string,
incident: string,
entity: string,
kind: App.Search.SearchKind | null,
type: string,
from: string,
to: string,
confidence: App.Assertions.Confidence | null,
disposition: App.Reviews.Disposition | null,
review_status: App.Reviews.ReviewStatus | null,
};
export type SectionCountsData = {
evidence: number | null,
assertions: number | null,
review: number | null,
investigations: number | null,
reports: number | null,
};
export type SkewMarkerData = {
correction_id: string,
source: string,
offset_seconds: number,
rationale: string,
partial: boolean,
};
export type SplitEntityResponse = {
source: App.Data.EntityData,
created: App.Data.EntityData,
};
export type StaleAction = {
message: string,
current: App.Data.ActionData,
code: string,
};
export type StaleAllowlistEntry = {
message: string,
current: App.Data.AllowlistEntryData,
code: string,
};
export type StaleAssertion = {
message: string,
current: App.Data.AssertionData,
code: string,
};
export type StaleClockSkewCorrection = {
message: string,
current: App.Data.ClockSkewCorrectionData,
code: string,
};
export type StaleEntity = {
message: string,
current: App.Data.EntityData,
code: string,
};
export type StaleInvestigation = {
message: string,
current: App.Data.InvestigationData,
code: string,
};
export type StaleOpenQuestion = {
message: string,
current: App.Data.OpenQuestionData,
code: string,
};
export type StaleRoleGrant = {
message: string,
current: App.Data.RoleGrantData,
code: string,
};
export type StaleVulnerability = {
message: string,
current: App.Data.VulnerabilityData,
code: string,
};
export type SupportChangeData = {
kind: App.Reviews.SupportChangeKind,
at: string,
reference: string,
via: string | null,
detail: string,
after_review: boolean,
};
export type TimelineEntityData = {
id: string,
reference: string,
name: string,
role: string | null,
};
export type TimelineEvidenceData = {
observation: string,
evidence_item_id: string,
evidence_reference: string,
reference: string,
};
export type TimelineFiltersData = {
entity: string | null,
kind: App.Timeline.ItemKind | null,
track: App.Timeline.Track | null,
type: string | null,
confidence: App.Assertions.Confidence | null,
review_status: App.Reviews.ReviewStatus | null,
from: string | null,
to: string | null,
as_of: string | null,
};
export type TimelineItemData = {
kind: App.Timeline.ItemKind,
id: string,
reference: string,
incident_reference: string,
track: App.Timeline.Track,
type: string,
type_label: string,
title: string | null,
content_withheld: boolean,
time: App.Data.TimelineTimeData,
entities: App.Data.TimelineEntityData[],
evidence: App.Data.TimelineEvidenceData[],
confidence: App.Assertions.Confidence | null,
disposition: App.Reviews.Disposition | null,
review_status: App.Reviews.ReviewStatus | null,
status: App.Actions.ActionStatus | null,
retracted: boolean,
};
export type TimelinePage = {
data: App.Data.TimelineItemData[],
unknown: App.Data.TimelineItemData[],
unknown_truncated: boolean,
next_cursor: string | null,
};
export type TimelinePageData = {
incident: App.Data.IncidentData,
timeline: App.Data.TimelinePage,
filters: App.Data.TimelineFiltersData,
};
export type TimelineTimeData = {
earliest: string | null,
latest: string | null,
stored_earliest: string | null,
stored_latest: string | null,
source_timestamp: string | null,
skew: App.Data.SkewMarkerData | null,
};
export type UploadPartData = {
number: number,
size: number,
url: string,
};
export type UploadPlanData = {
part_size: number,
part_count: number,
expires_at: string,
uploaded_count: number,
parts: App.Data.UploadPartData[],
};
export type VulnerabilityData = {
id: string,
reference: string,
kind: App.Vulnerabilities.VulnerabilityKind,
identifier: string,
title: string,
description: string | null,
cwes: string[],
cvss: App.Data.CvssData | null,
references: string[],
revision_id: string,
revision_number: number,
recorded_at: string,
recorded_by: string,
reason: string | null,
created_at: string,
};
export type VulnerabilityInstanceData = {
id: string,
reference: string,
vulnerability: App.Data.VulnerabilitySummaryData,
entity: App.Data.EntityRefData,
incidents: string[],
states: App.Data.VulnerabilityStateData[],
created_at: string,
created_by: string,
};
export type VulnerabilityInstancePage = {
data: App.Data.VulnerabilityInstanceData[],
next_cursor: string | null,
};
export type VulnerabilityPage = {
data: App.Data.VulnerabilityData[],
next_cursor: string | null,
};
export type VulnerabilityRevisionPage = {
data: App.Data.VulnerabilityData[],
next_cursor: string | null,
};
export type VulnerabilityStateData = {
dimension: App.Vulnerabilities.VulnerabilityDimension,
value: App.Estate.StateValue,
current: App.Data.EstateAssertionData | null,
pending: App.Data.EstateAssertionData[],
conflicts: App.Data.EstateAssertionData[],
};
export type VulnerabilitySummaryData = {
id: string,
reference: string,
kind: App.Vulnerabilities.VulnerabilityKind,
identifier: string,
title: string,
cvss_score: number | null,
severity: App.Vulnerabilities.CvssSeverity | null,
};
}
namespace Entities {
export type EntityKind = 'server' | 'application' | 'account' | 'ip' | 'domain' | 'process' | 'file' | 'dataset' | 'actor';
export type IdentifierNamespace = 'hostname' | 'fqdn' | 'ip' | 'mac' | 'aws_instance_id' | 'username' | 'email';
export type ImportStatus = 'created' | 'existing' | 'clash' | 'invalid';
export type MergeRefusal = 'entity.merge_itself' | 'entity.already_merged' | 'entity.merge_target_merged' | 'entity.merged' | 'entity.not_merged';
}
namespace Estate {
export type StateDimension = 'compromise' | 'containment' | 'remediation' | 'coverage';
export type StateValue = 'unknown' | 'suspected' | 'confirmed' | 'investigated_no_evidence' | 'not_compromised' | 'not_contained' | 'partially_contained' | 'contained' | 'not_started' | 'in_progress' | 'remediated' | 'not_investigated' | 'investigated_with_findings' | 'exposed' | 'not_exposed' | 'verified';
}
namespace Evidence {
export type EvidenceState = 'registered' | 'uploading' | 'verifying' | 'stored' | 'failed' | 'purged';
export type ReferenceKind = 'bytes' | 'lines' | 'record';
export type Sensitivity = 'standard' | 'restricted';
}
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
namespace Incidents {
export type Capability = 'incident.view' | 'incident.create' | 'role.grant' | 'evidence.read' | 'evidence.read_derived' | 'evidence.register' | 'evidence.read_restricted' | 'observation.read' | 'observation.submit' | 'observation.retract' | 'clock_skew.manage' | 'assertion.read' | 'assertion.propose' | 'assertion.review' | 'entity.read' | 'entity.register' | 'entity.manage' | 'action.read' | 'action.record' | 'vulnerability.read' | 'vulnerability.record' | 'vulnerability.manage' | 'timeline.read' | 'report.read' | 'report.publish' | 'run.record' | 'investigation.read' | 'investigation.manage';
export type Role = 'investigator' | 'reviewer' | 'blue_team_operator' | 'agent' | 'read_only_stakeholder';
}
namespace Investigations {
export type InvestigationLinkKind = 'agent_run' | 'assertion' | 'coverage_state_assertion';
export type InvestigationStatus = 'open' | 'paused' | 'concluded';
export type OpenQuestionStatus = 'open' | 'answered' | 'dropped';
}
namespace Models {
export type PrincipalKind = 'person' | 'agent';
}
namespace Observations {
export type ExtractionMethod = 'parser' | 'manual' | 'model';
export type ObservationKind = 'ocsf' | 'other';
export type SubmitStatus = 'created' | 'duplicate' | 'error';
}
namespace Purges {
export type PurgeSubject = 'incident' | 'evidence_item' | 'observation';
}
namespace Records {
export type AuditAction = 'created' | 'updated' | 'deleted' | 'exported' | 'purge_requested' | 'completed' | 'purged' | 'closed' | 'token_issued' | 'token_revoked';
export type AuditEntity = 'incidents' | 'role_grants' | 'evidence_items' | 'evidence_objects' | 'evidence_access_log' | 'observations' | 'observation_retractions' | 'clock_skew_corrections' | 'redaction_reviews' | 'assertions' | 'assessments' | 'reviews' | 'actions' | 'investigations' | 'investigation_links' | 'open_questions' | 'published_reports' | 'vulnerability_instance_incidents' | 'vulnerability_instances' | 'vulnerabilities' | 'entities' | 'agent_runs' | 'allowlist_entries' | 'purges' | 'principals';
}
namespace Redactions {
export type RedactionSubject = 'assertion' | 'published_report';
}
namespace References {
export type ReferenceType = 'INC' | 'EVD' | 'OBS' | 'AST' | 'ENT' | 'ACT' | 'INV' | 'RPT' | 'VUL' | 'VIN' | 'RUN' | 'GRT' | 'PRG' | 'CSC' | 'QST' | 'ALW';
}
namespace Reports {
export type ReportLimitationKind = 'unreviewed' | 'disputed' | 'stale' | 'single_source';
}
namespace Reviews {
export type Disposition = 'proposed' | 'accepted' | 'disputed' | 'refuted' | 'superseded' | 'withdrawn';
export type ReviewDecision = 'accept' | 'dispute' | 'refute' | 'supersede';
export type ReviewStatus = 'unreviewed' | 'reviewed' | 'stale';
export type SupportChangeKind = 'retraction' | 'clock_skew' | 'refutation' | 'purge';
}
namespace Search {
export type SearchKind = 'incident' | 'evidence' | 'observation' | 'assertion' | 'action' | 'entity' | 'investigation' | 'vulnerability';
export type SearchMatch = 'reference' | 'identifier' | 'text' | 'filter';
}
namespace Timeline {
export type ItemKind = 'observation' | 'assertion' | 'action';
export type Track = 'attacker' | 'exfiltration' | 'defender' | 'remediation' | 'investigation';
}
namespace Vulnerabilities {
export type CvssSeverity = 'none' | 'low' | 'medium' | 'high' | 'critical';
export type CvssVersion = '3.0' | '3.1' | '4.0';
export type VulnerabilityDimension = 'exposure' | 'exploitation' | 'remediation';
export type VulnerabilityKind = 'cve' | 'cwe' | 'local';
}
}
