declare namespace App {
namespace Accounts {
export type AvatarChoice = 'provider' | 'upload' | 'none';
export type AvatarSource = 'provider' | 'upload';
}
namespace Actions {
export type ActionRelation = 'mitigates' | 'remediates';
export type ActionStatus = 'planned' | 'in_progress' | 'done' | 'abandoned';
}
namespace Agents {
export type AgentTokenStatus = 'active' | 'revoked' | 'expired';
}
namespace Auth {
namespace Allowlist {
export type AllowlistKind = 'email' | 'username';
export type AllowlistSource = 'settings' | 'environment';
}
}
namespace Categories {
export type CategorySubject = 'event' | 'observation';
}
namespace Citations {
export type ClaimType = 'observation' | 'relationship' | 'verdict' | 'reference_link' | 'finding' | 'event' | 'clock_skew' | 'course_of_action' | 'indicator';
export type Stance = 'supports' | 'refutes';
}
namespace Data {
export type AcceptImportData = {
status: App.Imports.ImportRunStatus,
total: number,
done: number,
accepted: string[],
skipped: App.Data.AcceptSkippedData[],
problems: string[],
};
export type AcceptSkippedData = {
code: string,
reason: string,
};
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
export type ActionCountsData = {
all: number,
planned: number,
in_progress: number,
done: number,
abandoned: number,
};
export type ActionFormPageData = {
detail: App.Data.CourseOfActionDetailData | null,
owners: string[],
prefill: App.Data.ActionTargetData | null,
agent: boolean,
};
export type ActionListPageData = {
list: App.Data.CourseOfActionListData,
filter: string,
filter_error: string | null,
can_write: boolean,
total: number,
offset: number,
limit: number,
};
export type ActionPageData = {
detail: App.Data.CourseOfActionDetailData,
can_write: boolean,
};
export type ActionTargetData = {
relation: App.Actions.ActionRelation,
code: string,
kind: string,
name: string,
reference: boolean,
};
export type ActivityData = {
sequence: number,
occurred_at: string,
author: string,
author_kind: App.Models.PrincipalKind,
entity_type: string,
action: App.Records.AuditAction,
code: string | null,
review_state: App.Records.ReviewState | null,
count: number,
records: number,
};
export type AgentTokenData = {
id: string,
agent: string,
issued_by: string,
issued_at: string,
expires_at: string,
revoked_at: string | null,
last_used_at: string | null,
use_count: number,
status: App.Agents.AgentTokenStatus,
version: number,
};
export type AgentTokenIssued = {
id: string,
agent: string,
issued_by: string,
issued_at: string,
expires_at: string,
revoked_at: string | null,
last_used_at: string | null,
use_count: number,
status: App.Agents.AgentTokenStatus,
version: number,
token: string,
};
export type AllowlistData = {
entries: App.Data.AllowlistEntryData[],
primary: string | null,
providers: string[],
};
export type AllowlistEntryData = {
id: string | null,
kind: App.Auth.Allowlist.AllowlistKind,
provider: string | null,
value: string,
is_admin: boolean,
source: App.Auth.Allowlist.AllowlistSource,
version: number | null,
added_by: string | null,
added_at: string | null,
};
export type AttackPatternRefData = {
attack_id: string,
name: string,
};
export type AttentionItemData = {
kind: App.Data.AttentionKind,
code: string,
title: string,
detail: string,
};
export type AttentionKind = 'finding_unsupported' | 'finding_refuted' | 'evidence_pending' | 'token_expiring';
export type AuditEntryData = {
sequence: number,
occurred_at: string,
author: string,
entity_type: string,
action: string,
before: Record<string, unknown> | null,
after: Record<string, unknown> | null,
};
export type BulkResultData = {
matched: number,
changed: number,
skipped: number,
};
export type BundleExportData = {
id: string,
status: App.Timeline.ExportStatus,
sha256: string | null,
size_bytes: number | null,
record_count: number | null,
withheld_evidence: number | null,
withheld_citations: number | null,
error: string | null,
exported_by: string,
requested_at: string,
finished_at: string | null,
version: number,
};
export type CategoryData = {
id: string,
subject: App.Categories.CategorySubject,
kind: string | null,
name: string,
retired: boolean,
version: number,
};
export type CategorySettingsData = {
categories: App.Data.CategoryData[],
};
export type CitationData = {
id: string,
evidence: string,
evidence_title: string,
sha256: string,
stance: App.Citations.Stance,
locator: string,
excerpt: string,
cited_by: string,
cited_at: string,
restricted: boolean,
version: number,
};
export type CitedByData = {
code: string,
statement: string,
stance: App.Citations.Stance,
};
export type ClosedIncidentData = {
code: string,
title: string,
closed_at: string,
set_by: string,
years: App.Retention.RetentionYears,
expires_at: string,
purge: App.Retention.PurgeState,
version: number | null,
evidence_bytes: number,
};
export type ConflictData = {
message: string,
codes: string[],
};
export type CountData = {
label: string,
count: number,
};
export type CourseOfActionData = {
code: string,
name: string,
description: string,
description_html: string,
status: App.Actions.ActionStatus,
owner: string | null,
due: string | null,
done_at: string | null,
targets: App.Data.ActionTargetData[],
confidence: number | null,
review_state: App.Records.ReviewState,
support: App.Findings.Support.SupportState | null,
overdue: boolean,
citation_count: number,
author: string,
author_kind: App.Models.PrincipalKind,
recorded_at: string,
updated_at: string,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type CourseOfActionDetailData = {
action: App.Data.CourseOfActionData,
citations: App.Data.CitationData[],
cited_by: string[],
};
export type CourseOfActionListData = {
items: App.Data.CourseOfActionData[],
counts: App.Data.ActionCountsData,
};
export type CustodyEntryData = {
number: number,
occurred_at: string,
action: App.Evidence.CustodyAction,
by: string,
detail: string,
hash_verified: boolean,
};
export type DependentRollbackPreviewData = {
code: string,
imports: App.Data.RollbackPlanImportData[],
total: number,
blockers: App.Data.ImportDependentData[],
};
export type DevSnapshotData = {
id: number,
label: string,
pinned: boolean,
created_at: string,
tables: number,
rows: number,
};
export type DevSnapshotsData = {
snapshots: App.Data.DevSnapshotData[],
notice: string | null,
failure: string | null,
};
export type EventData = {
code: string,
kind: App.Timeline.EventKind,
actor_side: App.Timeline.ActorSide | null,
basis: App.Timeline.EventBasis | null,
confidence: number | null,
title: string,
description: string,
description_html: string,
time: string,
end_time: string | null,
recorded_time: string,
precision: App.Timeline.Precision,
original_timestamp: string,
source_zone: string,
skew: App.Data.SkewData | null,
other_skew_hosts: string[],
hosts: App.Data.ObservationRefData[],
user_accounts: App.Data.ObservationRefData[],
observations: App.Data.ObservationRefData[],
sources: App.Data.ObservationRefData[],
targets: App.Data.ObservationRefData[],
threat_actors: string[],
attack_patterns: string[],
software: string[],
author: string,
author_kind: App.Models.PrincipalKind,
recorded_at: string,
citation_count: number,
uncited: boolean,
review_state: App.Records.ReviewState,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
category: string | null,
category_retired: boolean,
highlight: App.Tags.TagColour | null,
};
export type EventDetailData = {
code: string,
kind: App.Timeline.EventKind,
actor_side: App.Timeline.ActorSide | null,
basis: App.Timeline.EventBasis | null,
confidence: number | null,
title: string,
description: string,
description_html: string,
time: string,
end_time: string | null,
recorded_time: string,
precision: App.Timeline.Precision,
original_timestamp: string,
source_zone: string,
skew: App.Data.SkewData | null,
other_skew_hosts: string[],
hosts: App.Data.ObservationRefData[],
user_accounts: App.Data.ObservationRefData[],
observations: App.Data.ObservationRefData[],
sources: App.Data.ObservationRefData[],
targets: App.Data.ObservationRefData[],
threat_actors: string[],
attack_patterns: string[],
attack_pattern_names: App.Data.AttackPatternRefData[],
software: string[],
author: string,
author_kind: App.Models.PrincipalKind,
recorded_at: string,
citation_count: number,
uncited: boolean,
review_state: App.Records.ReviewState,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
citations: App.Data.CitationData[],
cited_by: string[],
tags: App.Data.TagData[],
category: string | null,
category_retired: boolean,
};
export type EvidenceChoiceData = {
code: string,
title: string,
sha256: string,
};
export type EvidenceCitationData = {
code: string,
kind: App.Review.ReviewKind,
stance: App.Citations.Stance,
review_state: App.Records.ReviewState,
locator: string,
summary: string,
};
export type EvidenceCitedByData = {
citations: App.Data.EvidenceCitationData[],
};
export type EvidenceCountsData = {
registered: number,
pending: number,
failed: number,
restricted: number,
};
export type EvidenceData = {
code: string,
title: string,
type: App.Evidence.EvidenceType,
description: string,
description_html: string,
filename: string | null,
sha256: string,
size_bytes: number,
status: App.Evidence.EvidenceStatus,
source_system: string,
collection_method: string,
collected_at: string,
collected_by: string,
saved_at: string,
supersedes: string | null,
superseded_by: string[],
custody_entries: number,
version: number,
view: 'full',
redacted_from: string | null,
redacted_copies: string[],
restricted: boolean,
named_members: string[],
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
highlight: App.Tags.TagColour | null,
};
export type EvidenceDetailPageData = {
evidence: App.Data.EvidenceData | App.Data.RestrictedEvidenceData,
custody: App.Data.CustodyEntryData[],
members: App.Data.EvidenceMemberData[],
can_write: boolean,
can_manage: boolean,
threshold_bytes: number,
cited_by: App.Data.EvidenceCitedByData,
};
export type EvidenceListPageData = {
items: (App.Data.EvidenceData | App.Data.RestrictedEvidenceData)[],
can_add: boolean,
total: number,
offset: number,
limit: number,
counts: App.Data.EvidenceCountsData,
filter: string,
filter_error: string | null,
};
export type EvidenceMemberData = {
username: string,
role: App.Incidents.Role,
};
export type EvidenceNewPageData = {
members: App.Data.EvidenceMemberData[],
threshold_bytes: number,
may_loosen: boolean,
};
export type ExportsPageData = {
default_ceiling: App.Records.Tlp,
stix: App.Data.StixExportData[],
bundles: App.Data.BundleExportData[],
timeline: App.Data.TimelineExportData[],
reports: App.Data.ReportExportData[],
can_bundle: boolean,
can_name_individuals: boolean,
closed: boolean,
};
export type FilterFieldData = {
name: string,
values: string[],
hint: string,
compares: boolean,
};
export type FilterFieldsData = {
list: App.Filters.FilterList,
fields: App.Data.FilterFieldData[],
};
export type FindingCitationData = {
id: string,
target: string,
kind: App.Findings.Support.NodeKind,
stance: App.Citations.Stance,
label: string,
note: string,
locator: string,
excerpt: string,
sha256: string | null,
restricted: boolean,
cited_by: string,
cited_at: string,
review_state: App.Records.ReviewState,
author: string,
author_kind: App.Models.PrincipalKind,
version: number,
};
export type FindingCountsData = {
all: number,
supported: number,
unsupported: number,
refuted: number,
cycle: number,
};
export type FindingData = {
code: string,
statement: string,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
state: App.Findings.Support.SupportState,
supported: boolean,
problems: ("no_evidence" | "cycle" | "rejected" | "proposed")[],
why: string | null,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
updated_at: string,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
highlight: App.Tags.TagColour | null,
};
export type FindingDetailData = {
code: string,
statement: string,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
state: App.Findings.Support.SupportState,
supported: boolean,
problems: ("no_evidence" | "cycle" | "rejected" | "proposed")[],
why: string | null,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
updated_at: string,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
created_at: string,
narrative: string,
narrative_html: string,
citations: App.Data.FindingCitationData[],
cited_by: App.Data.CitedByData[],
support: App.Data.SupportData,
tags: App.Data.TagData[],
};
export type FindingHistoryEntryData = {
sequence: number,
occurred_at: string,
author: string,
summary: string,
};
export type FindingListData = {
items: App.Data.FindingData[],
counts: App.Data.FindingCountsData,
filter: string,
filter_error: string | null,
};
export type FindingListPageData = {
list: App.Data.FindingListData,
total: number,
offset: number,
limit: number,
};
export type FindingPageData = {
finding: App.Data.FindingDetailData,
history: App.Data.FindingHistoryEntryData[],
};
export type GraphData = {
root: string,
depth: number,
nodes: App.Data.GraphNodeData[],
edges: App.Data.GraphEdgeData[],
total_observations: number,
next_hop_adds: number,
available_types: string[],
references: App.Data.GraphReferenceData[],
};
export type GraphEdgeData = {
code: string,
type: string,
source: string,
target: string,
start_time: string | null,
stop_time: string | null,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
description: string,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
citations: App.Data.CitationData[],
};
export type GraphEventData = {
code: string,
title: string,
description: string,
time: string,
review_state: App.Records.ReviewState,
author_kind: App.Models.PrincipalKind,
role: App.Timeline.EventLinkRole,
actor_side: App.Timeline.ActorSide | null,
basis: App.Timeline.EventBasis | null,
};
export type GraphNodeData = {
code: string,
kind: App.Observations.Kind,
name: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
depth: number,
hidden_neighbours: number,
verdicts: App.Data.GraphVerdictData[],
events: App.Data.GraphEventData[],
reach: App.Data.ReachData[],
};
export type GraphReferenceData = {
source: string,
field: string,
target: string,
};
export type GraphVerdictData = {
code: string,
verdict: App.Observations.VerdictValue,
review_state: App.Records.ReviewState,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
created_by: string,
created_by_agent: boolean,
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
export type HistoryChangeData = {
field: string,
before: string,
after: string,
};
export type HistoryEntryData = {
id: number,
occurred_at: string,
author: string,
subject: string,
action: string,
changes: App.Data.HistoryChangeData[],
};
export type ImportData = {
code: string,
status: App.Imports.ImportRunStatus,
source: string | null,
bundle_version: string | null,
sha256: string,
problems: string[],
author: string,
author_kind: string,
author_issuer: string | null,
received_at: string,
finished_at: string | null,
review_state: App.Records.ReviewState,
records: number,
created: number,
matched: number,
warnings: number,
rolled_back_at: string | null,
rolled_back_by: string | null,
counts: App.Data.ImportTypeCountData[],
validation_warnings: App.Data.ImportWarningData[],
duplicates: App.Data.ImportDuplicateData[],
version: number,
parser: App.Data.ImportParserData | null,
review: App.Data.ImportReviewCountsData,
rolled_back: number,
};
export type ImportDependentData = {
claim: string,
kind: string,
author: string,
author_kind: string,
cites: string,
effect: string,
};
export type ImportDuplicateData = {
code: string,
of: string,
value: string,
};
export type ImportListPageData = {
imports: App.Data.ImportData[],
status: string,
counts: Record<string, number>,
can_push: boolean,
total: number,
offset: number,
limit: number,
};
export type ImportPageData = {
import: App.Data.ImportData,
can_accept: boolean,
can_rollback: boolean,
can_rollback_dependents: boolean,
can_restore: boolean,
};
export type ImportParserData = {
name: string,
version: string,
options: Record<string, any> | null,
mapping_sha256: string | null,
};
export type ImportRecordData = {
code: string,
type: App.Imports.RecordType,
record: string,
outcome: App.Imports.Outcome,
warnings: string[],
review_state: App.Records.ReviewState,
tombstoned: boolean,
};
export type ImportRecordsData = {
total: number,
items: App.Data.ImportRecordData[],
};
export type ImportResultData = {
batch: App.Data.ImportData,
already_imported: boolean,
};
export type ImportReviewCountsData = {
proposed: number,
accepted: number,
rejected: number,
};
export type ImportRollbackData = {
root: string,
rolled_back_at: string,
rolled_back_by: string,
imports: App.Data.ImportData[],
};
export type ImportTypeCountData = {
type: App.Imports.RecordType,
records: number,
created: number,
matched: number,
review: App.Data.ImportReviewCountsData,
};
export type ImportWarningData = {
message: string,
count: number,
type: App.Imports.RecordType,
};
export type IncidentContextData = {
incident: App.Data.IncidentData,
counts: App.Data.SectionCountsData,
};
export type IncidentCounts = {
members: number,
};
export type IncidentData = {
code: string,
title: string,
summary: string,
summary_html: string,
status: App.Incidents.IncidentStatus,
your_role: App.Incidents.Role,
default_tlp: App.Records.Tlp,
default_pap: App.Records.Pap,
version: number,
created_at: string,
last_activity_at: string,
counts: App.Data.IncidentCounts,
retention: App.Data.RetentionData | null,
};
export type IncidentRowData = {
incident: App.Data.IncidentData,
lead: string | null,
to_review: number,
};
export type IndicatorCountsData = {
all: number,
current: number,
expired: number,
};
export type IndicatorData = {
code: string,
name: string,
description: string,
description_html: string,
pattern_type: App.Indicators.PatternType,
pattern: string,
pattern_version: string | null,
valid_from: string,
valid_until: string | null,
expired: boolean,
indicator_types: App.Indicators.IndicatorType[],
kill_chain_phases: App.Indicators.Tactic[],
links: App.Data.IndicatorLinkData[],
confidence: number | null,
review_state: App.Records.ReviewState,
support: App.Findings.Support.SupportState,
citation_count: number,
author: string,
author_kind: App.Models.PrincipalKind,
recorded_at: string,
updated_at: string,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type IndicatorDetailData = {
indicator: App.Data.IndicatorData,
citations: App.Data.CitationData[],
cited_by: string[],
};
export type IndicatorFormPageData = {
detail: App.Data.IndicatorDetailData | null,
agent: boolean,
};
export type IndicatorLinkData = {
relation: App.Indicators.IndicatorRelation,
code: string,
kind: string,
name: string,
reference: boolean,
};
export type IndicatorListData = {
items: App.Data.IndicatorData[],
counts: App.Data.IndicatorCountsData,
};
export type IndicatorListPageData = {
list: App.Data.IndicatorListData,
pattern_type: App.Indicators.PatternType | null,
valid: App.Indicators.Validity | null,
filter: string,
filter_error: string | null,
can_write: boolean,
total: number,
offset: number,
limit: number,
};
export type IndicatorPageData = {
detail: App.Data.IndicatorDetailData,
can_write: boolean,
};
export type ManagedTagData = {
name: string,
color: App.Tags.TagColour | null,
scope: App.Tags.TagScope,
exportable: boolean,
version: number,
uses: number,
};
export type ManifestEntryData = {
code: string,
sha256: string,
size_bytes: number,
status: string,
};
export type MarkdownPreviewData = {
html: string,
};
export type MarkingsData = {
code: string,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
version: number,
tlp_inherited: boolean,
pap_inherited: boolean,
};
export type MemberData = {
username: string,
display_name: string,
role: App.Incidents.Role,
added_by: string,
added_at: string,
version: number,
tlp: App.Records.Tlp | null,
pap: App.Records.Pap | null,
avatar_url: string | null,
};
export type MemberRowData = {
member: App.Data.MemberData,
restricted: string[],
};
export type MembersPageData = {
members: App.Data.MemberRowData[],
tokens: App.Data.AgentTokenData[],
can_manage: boolean,
can_tokens: boolean,
can_mint_tokens: boolean,
};
export type MergeCollisionData = {
absorbed: string,
survivor: string,
};
export type MergeData = {
id: string,
absorbed: string,
survivor: App.Data.ObservationData,
duplicate_of: App.Data.RelationshipData,
moves: App.Data.MergeMoveData[],
};
export type MergeFieldData = {
field: string,
survivor: string | null,
absorbed: string | null,
state: App.Observations.Merge.FieldState,
};
export type MergeMoveData = {
name: string,
label: string,
count: number,
collisions: App.Data.MergeCollisionData[],
};
export type MergePreviewData = {
survivor: App.Data.ObservationData,
absorbed: App.Data.ObservationData,
fields: App.Data.MergeFieldData[],
moves: App.Data.MergeMoveData[],
proposed: App.Data.ProposedMoveData[],
};
export type MergeRecordData = {
id: string,
survivor: string,
absorbed: string,
duplicate_of: string,
merged_by: string,
merged_at: string,
reversed: boolean,
reversed_by: string | null,
reversed_at: string | null,
};
export type MultipartUploadData = {
evidence: App.Data.EvidenceData,
upload_id: string,
part_bytes: number,
parts: App.Evidence.UploadPart[],
};
export type NvdFeedData = {
name: string,
sha256: string,
last_modified: string | null,
cve_count: number,
fetched_at: string,
};
export type NvdImportedData = {
items: App.Data.ReferenceItemData[],
};
export type NvdRunData = {
id: string,
status: App.ReferenceData.ImportStatus,
started_at: string | null,
finished_at: string | null,
message: string | null,
};
export type NvdStatusData = {
cve_count: number,
feeds: App.Data.NvdFeedData[],
last_run: App.Data.NvdRunData | null,
items_created: number,
items_updated: number,
};
export type ObservationChoiceData = {
code: string,
kind: App.Observations.Kind,
name: string,
};
export type ObservationData = {
code: string,
kind: App.Observations.Kind,
name: string,
attributes: Record<string, string | number | null>,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
created_at: string,
updated_at: string,
relationships: number,
merged_into: string | null,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
category: string | null,
category_retired: boolean,
};
export type ObservationDetailData = {
code: string,
kind: App.Observations.Kind,
name: string,
attributes: Record<string, string | number | null>,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
created_at: string,
updated_at: string,
relationships: number,
merged_into: string | null,
version: number,
outgoing: App.Data.RelationshipData[],
incoming: App.Data.RelationshipData[],
citations: App.Data.CitationData[],
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
category: string | null,
category_retired: boolean,
};
export type ObservationFormData = {
observations: App.Data.ObservationChoiceData[],
evidence: App.Data.EvidenceChoiceData[],
relationship_types: App.Observations.RelationshipType[],
agent: boolean,
};
export type ObservationHistoryData = {
total: number,
entries: App.Data.HistoryEntryData[],
next_cursor: number | null,
};
export type ObservationListPageData = {
rows: App.Data.ObservationRowData[],
total: number,
offset: number,
limit: number,
q: string,
filter: string,
filter_error: string | null,
kind: App.Observations.Kind | null,
review_state: App.Records.ReviewState | null,
verdict: App.Observations.VerdictValue | null,
kind_counts: Record<string, number>,
live: number,
proposed: number,
first_proposed: string | null,
merged: number,
show_merged: boolean,
can_write: boolean,
};
export type ObservationPageData = {
observation: App.Data.ObservationDetailData,
children: App.Data.ObservationRowData[],
installs: App.Data.ObservationRowData[],
reach: App.Data.ReachData[],
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
can_write: boolean,
can_merge: boolean,
};
export type ObservationRefData = {
code: string,
kind: App.Observations.Kind,
name: string,
};
export type ObservationRowData = {
observation: App.Data.ObservationData,
verdict: App.Observations.VerdictValue | null,
events: number,
tlp_inherited: boolean,
pap_inherited: boolean,
};
export type OverviewData = {
lead: string | null,
stats: App.Data.OverviewStatsData,
attention: App.Data.AttentionItemData[],
activity: App.Data.ActivityData[],
members: App.Data.MemberData[],
agents: App.Data.AgentTokenData[],
key_findings: App.Data.FindingData[],
story: App.Data.OverviewStoryData,
};
export type OverviewEventData = {
code: string,
title: string,
time: string,
};
export type OverviewStatsData = {
observations: number,
hosts: number,
ip_addresses: number,
evidence: number,
evidence_pending: number,
evidence_restricted: number,
findings: number,
findings_supported: number,
findings_unsupported: number,
findings_refuted: number,
events: number,
clock_skews: number,
review: number,
};
export type OverviewStoryData = {
first: App.Data.OverviewEventData | null,
last: App.Data.OverviewEventData | null,
events: number,
};
export type PreviewData = {
filename: string | null,
start: number,
lines: string[],
total_lines: number,
};
export type PrincipalChoiceData = {
username: string,
display_name: string,
};
export type PrincipalData = {
id: string,
kind: App.Models.PrincipalKind,
username: string,
display_name: string,
is_admin: boolean,
avatar_url: string | null,
};
export type PrincipalDirectoryData = {
principals: App.Data.PrincipalChoiceData[],
};
export type ProposalData = {
id: string,
action: App.ReferenceData.ProposalAction,
state: App.ReferenceData.ProposalState,
kind: App.ReferenceData.RefKind,
name: string,
reference: string | null,
change: Record<string, unknown>,
proposed_by: string,
proposed_at: string,
reviewed_by: string | null,
reason: string,
version: number,
};
export type ProposedMoveData = {
code: string,
author: string,
author_kind: App.Models.PrincipalKind,
};
export type PurgePreviewData = {
code: string,
title: string,
closed_at: string,
expires_at: string,
eligible: boolean,
evidence_items: number,
evidence_bytes: number,
case_data: App.Data.CountData[],
manifest_hashes: number,
manifest_sha256: string,
};
export type PurgeRequestedData = {
code: string,
};
export type ReachData = {
exposure: string,
exposure_name: string,
software: string,
host: string,
host_name: string,
via: string,
};
export type RecordListPageData = {
rows: App.Data.RecordRowData[],
total: number,
offset: number,
limit: number,
filter: string,
filter_error: string | null,
};
export type RecordRowData = {
type: App.Tags.Taggable,
code: string,
title: string | null,
review_state: App.Records.ReviewState | null,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tags: App.Data.TagData[],
path: string,
};
export type ReferenceCountsData = {
threat_actor: number,
intrusion_set: number,
attack_pattern: number,
vulnerability: number,
malware: number,
tool: number,
};
export type ReferenceDetailData = {
code: string,
kind: App.ReferenceData.RefKind,
name: string,
external_id: string | null,
description: string,
description_html: string,
attributes: Record<string, unknown>,
version: number,
updated_at: string,
attack_patterns: number,
uses: App.Data.ReferenceRelatedData[],
used_by: App.Data.ReferenceRelatedData[],
attributed_to: App.Data.ReferenceRelatedData[],
history: App.Data.ReferenceHistoryData[],
};
export type ReferenceHistoryData = {
at: string,
by: string,
text: string,
};
export type ReferenceImportData = {
id: string,
status: App.ReferenceData.ImportStatus,
source: string,
counts: Record<string, number> | null,
skipped: number,
error: string | null,
created_at: string,
finished_at: string | null,
};
export type ReferenceItemData = {
code: string,
kind: App.ReferenceData.RefKind,
name: string,
external_id: string | null,
description: string,
description_html: string,
attributes: Record<string, unknown>,
version: number,
updated_at: string,
attack_patterns: number,
};
export type ReferenceLinkData = {
code: string,
type: App.ReferenceData.LinkType,
source_type: App.ReferenceData.LinkSource,
source: string,
source_name: string,
reference: App.Data.ReferenceRelatedData,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
description: string,
description_html: string,
review_state: App.Records.ReviewState,
created_by: string,
created_at: string,
citations: App.Data.CitationData[],
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type ReferenceListData = {
can_edit: boolean,
can_propose: boolean,
items: App.Data.ReferenceItemData[],
total: number,
counts: App.Data.ReferenceCountsData,
last_sync: App.Data.ReferenceSyncData | null,
};
export type ReferenceRelatedData = {
code: string,
kind: App.ReferenceData.RefKind,
name: string,
external_id: string | null,
};
export type ReferenceSyncData = {
source: string,
at: string,
counts: Record<string, number>,
};
export type RefutationData = {
code: string,
kind: App.Findings.Support.NodeKind,
label: string,
};
export type RelationshipData = {
code: string,
type: string,
source: App.Data.RelationshipRefData,
target: App.Data.RelationshipRefData,
start_time: string | null,
stop_time: string | null,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
description: string,
description_html: string,
created_by: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
created_at: string,
citations: App.Data.CitationData[],
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type RelationshipRefData = {
code: string,
kind: App.Observations.Kind,
name: string,
};
export type RelationshipTypeData = {
name: string,
description: string,
pairs: App.Observations.Kind[][] | null,
};
export type ReliantFindingData = {
code: string,
statement: string,
};
export type ReportActionData = {
code: string,
name: string,
description: string,
status: App.Actions.ActionStatus,
targets: App.Data.ActionTargetData[],
owner: string | null,
due: string | null,
done_at: string | null,
confidence: number | null,
footnotes: number[],
};
export type ReportCitedExcludedData = {
code: string,
cited_by: string[],
};
export type ReportContentData = {
incident_code: string,
incident_title: string,
incident_status: App.Incidents.IncidentStatus,
summary: string,
banner: App.Records.Tlp,
ceiling: App.Records.Tlp,
findings: App.Data.ReportStatementData[],
timeline: App.Data.ReportStatementData[],
omitted: App.Data.ReportOmittedData,
footnotes: App.Data.ReportFootnoteData[],
summary_footnotes: number[],
actions_taken: App.Data.ReportActionData[],
outstanding_actions: App.Data.ReportActionData[],
indicators: App.Data.ReportIndicatorData[],
selection: App.Data.ReportSelectionData | null,
};
export type ReportData = {
code: string,
status: App.Reports.ReportStatus,
generated_by: string,
generated_at: string,
approved_by: string | null,
approved_at: string | null,
version: number,
content: App.Data.ReportContentData,
};
export type ReportEligibleItemData = {
code: string,
label: string,
selected: boolean,
highlighted: boolean,
};
export type ReportEligibleSectionData = {
section: App.Reports.Selection.ReportSection,
label: string,
items: App.Data.ReportEligibleItemData[],
quick: App.Data.ReportQuickSelectData[],
};
export type ReportExportData = {
id: string,
report: string,
format: App.Reports.ReportFormat,
status: App.Timeline.ExportStatus,
sha256: string | null,
size_bytes: number | null,
error: string | null,
exported_by: string,
requested_at: string,
finished_at: string | null,
version: number,
ceiling: App.Records.Tlp,
omitted_above_ceiling: number,
citations_withheld: number,
};
export type ReportFootnoteData = {
n: number,
kind: string,
reference: string,
title: string,
sha256: string,
stance: string,
locator: string,
excerpt: string,
via: string,
};
export type ReportHtmlData = {
summary_html: string,
statements: App.Data.ReportStatementHtmlData[],
};
export type ReportIndicatorData = {
code: string,
name: string,
pattern_type: App.Indicators.PatternType,
pattern: string,
valid_from: string,
valid_until: string | null,
indicator_types: string[],
confidence: number | null,
footnotes: number[],
};
export type ReportListPageData = {
reports: App.Data.ReportSummaryData[],
status: string,
counts: Record<string, number>,
can_generate: boolean,
default_ceiling: App.Records.Tlp,
ceilings: App.Records.Tlp[],
};
export type ReportOmittedData = {
findings_not_supported: number,
findings_refuted: number,
findings_unreviewed: number,
events_not_supported: number,
events_unreviewed: number,
above_ceiling: number,
citations_withheld: number,
actions_not_supported: number,
actions_abandoned: number,
actions_unreviewed: number,
indicators_not_supported: number,
indicators_unreviewed: number,
excluded_by_selection: number,
};
export type ReportPageData = {
report: App.Data.ReportData,
html: App.Data.ReportHtmlData,
exports: App.Data.ReportExportData[],
can_generate: boolean,
can_approve: boolean,
can_export: boolean,
default_ceiling: App.Records.Tlp,
ceilings: App.Records.Tlp[],
};
export type ReportQuickSelectData = {
kind: App.Reports.Selection.QuickSelectKind,
name: string,
codes: string[],
};
export type ReportSelectionData = {
events_mode: App.Reports.Selection.EventsMode,
excluded: string[],
chosen: string[],
cited_but_excluded: App.Data.ReportCitedExcludedData[],
events_layout: App.Reports.Selection.EventsLayout,
finding_order: string[],
};
export type ReportSelectionPreviewData = {
sections: App.Data.ReportEligibleSectionData[],
events_mode: App.Reports.Selection.EventsMode,
events_total: number,
events_highlighted: number,
events_selected: number,
cited_but_excluded: App.Data.ReportCitedExcludedData[],
events_layout: App.Reports.Selection.EventsLayout,
};
export type ReportStatementData = {
code: string,
text: string,
detail: string,
time: string | null,
confidence: number | null,
footnotes: number[],
title: string,
context: string,
category: string | null,
actor_side: App.Timeline.ActorSide | null,
basis: App.Timeline.EventBasis | null,
};
export type ReportStatementHtmlData = {
code: string,
detail_html: string,
};
export type ReportSummaryData = {
code: string,
status: App.Reports.ReportStatus,
banner: App.Records.Tlp,
finding_count: number,
event_count: number,
generated_by: string,
generated_at: string,
approved_by: string | null,
approved_at: string | null,
version: number,
};
export type RestrictedEvidenceData = {
view: 'restricted',
code: string,
sha256: string,
leads: string[],
named_members: string[],
};
export type RetentionData = {
years: App.Retention.RetentionYears,
closed_at: string,
expires_at: string,
set_by: string,
version: number,
};
export type RetentionOverviewData = {
default_years: number,
allowed_years: number[],
closed: App.Data.ClosedIncidentData[],
tombstones: App.Data.TombstoneData[],
};
export type ReverbClientData = {
key: string,
host: string,
port: number,
scheme: string,
};
export type ReviewAgentCountData = {
name: string,
count: number,
};
export type ReviewCitationData = {
code: string,
kind: App.Findings.Support.NodeKind,
stance: App.Citations.Stance,
label: string,
locator: string,
excerpt: string,
};
export type ReviewClaimData = {
code: string,
kind: App.Review.ReviewKind,
claim: string,
author: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
support: App.Findings.Support.SupportState | null,
counted_links: number,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
proposed_at: string,
import_code: string | null,
tags: App.Data.TagData[],
};
export type ReviewCountsData = {
all: number,
finding: number,
relationship: number,
verdict: number,
reference_link: number,
observation: number,
event: number,
clock_skew: number,
course_of_action: number,
indicator: number,
};
export type ReviewDetailData = {
code: string,
kind: App.Review.ReviewKind,
claim: string,
author: string,
author_kind: App.Models.PrincipalKind,
review_state: App.Records.ReviewState,
support: App.Findings.Support.SupportState | null,
counted_links: number,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
proposed_at: string,
import_code: string | null,
author_issuer: string | null,
reviewed_by: string | null,
reviewed_at: string | null,
reason: string,
citations: App.Data.ReviewCitationData[],
support_detail: App.Data.SupportData | null,
relied_on_by: App.Data.ReliantFindingData[],
};
export type ReviewImportCountData = {
import_code: string,
count: number,
};
export type ReviewQueueData = {
items: App.Data.ReviewClaimData[],
counts: App.Data.ReviewCountsData,
agents: App.Data.ReviewAgentCountData[],
imports: App.Data.ReviewImportCountData[],
};
export type ReviewTotalData = {
count: number,
};
export type RollbackPlanImportData = {
code: string,
source: string | null,
author: string,
author_kind: string,
counts: Record<string, number>,
total: number,
};
export type RollbackPreviewData = {
code: string,
counts: Record<string, number>,
total: number,
dependents: App.Data.ImportDependentData[],
};
export type SavedFilterData = {
id: string,
name: string,
list: App.Filters.FilterList,
filters: App.Data.TimelineFilterData | null,
query: string | null,
columns: string[],
saved_by: string,
saved_at: string,
version: number,
};
export type SearchHitData = {
kind: App.Search.HitKind,
code: string,
title: string | null,
path: string,
};
export type SearchResultsData = {
hits: App.Data.SearchHitData[],
};
export type SectionCountsData = {
observations: number,
evidence: number,
findings: number,
events: number,
review: number,
indicators: number,
actions: number,
};
export type SettingsData = {
default_tlp: App.Records.Tlp,
default_pap: App.Records.Pap,
version: number,
};
export type SkewData = {
code: string,
review_state: App.Records.ReviewState,
host: App.Data.ObservationRefData,
offset_seconds: number,
label: string,
note: string,
evidence: string[],
recorded_by: string,
recorded_at: string,
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type StaleAgentToken = {
message: string,
current: App.Data.AgentTokenData,
};
export type StaleAllowlistEntry = {
message: string,
current: App.Data.AllowlistEntryData,
};
export type StaleCategory = {
message: string,
current: App.Data.CategoryData,
};
export type StaleCitation = {
message: string,
current: App.Data.CitationData,
};
export type StaleClockSkew = {
message: string,
current: App.Data.SkewData,
};
export type StaleCourseOfAction = {
message: string,
current: App.Data.CourseOfActionData,
};
export type StaleEvent = {
message: string,
current: App.Data.EventData,
};
export type StaleFinding = {
message: string,
current: App.Data.FindingData,
};
export type StaleFindingCitation = {
message: string,
current: App.Data.FindingCitationData,
};
export type StaleIncident = {
message: string,
current: App.Data.IncidentData,
};
export type StaleIndicator = {
message: string,
current: App.Data.IndicatorData,
};
export type StaleMarkings = {
message: string,
current: App.Data.MarkingsData,
};
export type StaleMember = {
message: string,
current: App.Data.MemberData,
};
export type StaleObservation = {
message: string,
current: App.Data.ObservationData,
};
export type StaleProposal = {
message: string,
current: App.Data.ProposalData,
};
export type StaleReference = {
message: string,
current: App.Data.ReferenceItemData,
};
export type StaleReferenceLink = {
message: string,
current: App.Data.ReferenceLinkData,
};
export type StaleRelationship = {
message: string,
current: App.Data.RelationshipData,
};
export type StaleReport = {
message: string,
current: App.Data.ReportData,
};
export type StaleRetention = {
message: string,
current: App.Data.ClosedIncidentData,
};
export type StaleSavedFilter = {
message: string,
current: App.Data.SavedFilterData,
};
export type StaleSettings = {
message: string,
current: App.Data.SettingsData,
};
export type StaleTag = {
message: string,
current: App.Data.ManagedTagData,
};
export type StaleVerdict = {
message: string,
current: App.Data.VerdictData,
};
export type StatusChangeData = {
code: string,
from: App.Incidents.IncidentStatus | null,
to: App.Incidents.IncidentStatus | null,
reason: string,
at: string,
by: string,
};
export type StatusPageData = {
history: App.Data.StatusChangeData[],
can_change: boolean,
default_years: number,
allowed_years: number[],
open_actions: App.Data.CourseOfActionData[],
};
export type StixExportData = {
id: string,
status: App.Timeline.ExportStatus,
ceiling: App.Records.Tlp,
name_individuals: boolean,
sha256: string | null,
size_bytes: number | null,
object_count: number | null,
omitted_above_ceiling: number | null,
citations_withheld: number | null,
error: string | null,
exported_by: string,
requested_at: string,
finished_at: string | null,
version: number,
};
export type SupportData = {
state: App.Findings.Support.SupportState,
supported: boolean,
refuted: boolean,
counted_links: number,
problems: App.Data.SupportProblemData[],
refuted_by: App.Data.RefutationData[],
tree: App.Data.SupportNodeData,
};
export type SupportNodeData = {
code: string,
kind: App.Findings.Support.NodeKind,
label: string,
counted: boolean,
end: App.Findings.Support.BranchEnd | null,
children: App.Data.SupportNodeData[],
};
export type SupportProblemData = {
kind: App.Findings.Support.Problem,
path: string[],
detail: string,
};
export type SystemTagsPageData = {
tags: App.Data.ManagedTagData[],
};
export type TagData = {
name: string,
color: App.Tags.TagColour | null,
scope: App.Tags.TagScope,
};
export type TagRemovedData = {
uses_removed: number,
};
export type TagsPageData = {
tags: App.Data.ManagedTagData[],
can_manage: boolean,
};
export type TimelineColumnData = {
key: string,
label: string,
};
export type TimelineCountData = {
value: string,
label: string,
count: number,
};
export type TimelineCountsData = {
kind: App.Data.TimelineCountData[],
review_state: App.Data.TimelineCountData[],
citations: App.Data.TimelineCountData[],
host: App.Data.TimelineCountData[],
threat_actor: App.Data.TimelineCountData[],
actor_side: App.Data.TimelineCountData[],
basis: App.Data.TimelineCountData[],
};
export type TimelineData = {
total: number,
matched: number,
uncited: number,
columns: App.Data.TimelineColumnData[],
available_columns: App.Data.TimelineColumnData[],
events: App.Data.EventData[],
counts: App.Data.TimelineCountsData,
};
export type TimelineExportData = {
id: string,
format: App.Timeline.ExportFormat,
status: App.Timeline.ExportStatus,
sha256: string | null,
size_bytes: number | null,
event_count: number | null,
error: string | null,
exported_by: string,
requested_at: string,
finished_at: string | null,
version: number,
ceiling: App.Records.Tlp,
omitted_above_ceiling: number | null,
};
export type TimelineExportPageData = {
default_ceiling: App.Records.Tlp,
exports: App.Data.TimelineExportData[],
filters: Record<string, any>,
};
export type TimelineFilterData = {
review_state: ("proposed" | "accepted" | "rejected")[],
host: string[],
user_account: string[],
observation: string[],
time_from: string | null,
time_to: string | null,
kind: ("authentication" | "execution" | "network" | "file" | "other" | "incident_status")[],
text: string,
threat_actor: string,
attack_pattern: string,
author: string,
citations: App.Timeline.CitationFilter,
include_host_ips: boolean,
tag: string[],
category: string,
highlighted: boolean,
filter: string,
actor_side: ("attacker" | "responder" | "other" | "unknown")[],
basis: ("measured" | "inferred" | "assumed" | "owner-stated" | "unresolved")[],
facts: boolean,
};
export type TimelinePageData = {
timeline: App.Data.TimelineData,
filter: App.Data.TimelineFilterData,
saved_filters: App.Data.SavedFilterData[],
can_write: boolean,
event: App.Data.EventDetailData | null,
};
export type TombstoneData = {
code: string,
title: string,
opened_at: string,
closed_at: string,
purged_at: string,
purged_by: string,
retention_years: App.Retention.RetentionYears,
retention_set_by: string,
expires_at: string,
manifest: App.Data.ManifestEntryData[],
manifest_sha256: string,
bytes_removed: boolean,
};
export type UploadPolicyData = {
path: App.Evidence.UploadPath,
threshold_bytes: number,
};
export type VerdictData = {
code: string,
observation: string,
observation_name: string,
verdict: App.Observations.VerdictValue,
confidence: number | null,
confidence_label: App.Records.Confidence | null,
review_state: App.Records.ReviewState,
created_by: string,
created_by_agent: boolean,
created_at: string,
citations: App.Data.CitationData[],
version: number,
tlp: App.Records.Tlp,
pap: App.Records.Pap,
tlp_inherited: boolean,
pap_inherited: boolean,
tags: App.Data.TagData[],
};
export type VerdictTargetData = {
code: string,
name: string,
kind: App.Observations.Kind,
};
export type VerificationData = {
status: App.Evidence.VerificationStatus,
sha256: string | null,
matches: boolean | null,
checked_at: string | null,
};
}
namespace Evidence {
export type CustodyAction = 'collected' | 'accessed' | 'transferred' | 'exported' | 'verified' | 'restriction_changed' | 'redaction_created';
export type EvidenceStatus = 'pending' | 'registered' | 'failed';
export type EvidenceType = 'file' | 'log_extract' | 'command_output' | 'screenshot' | 'written_observation';
export type UploadPart = {
number: number,
url: string,
};
export type UploadPath = 'inline' | 'multipart';
export type VerificationStatus = 'complete' | 'queued';
}
namespace Filters {
export type FilterList = 'timeline' | 'observations' | 'findings' | 'evidence' | 'indicators' | 'actions' | 'relationships' | 'verdicts' | 'review' | 'records';
}
namespace Findings {
export type CitationTarget = 'relationship' | 'finding' | 'verdict' | 'reference_link' | 'event' | 'course_of_action' | 'indicator';
export type SupportFilter = 'all' | 'supported' | 'unsupported' | 'refuted' | 'cycle';
namespace Support {
export type BranchEnd = 'evidence' | 'no_evidence' | 'cycle' | 'rejected' | 'proposed';
export type NodeKind = 'evidence' | 'relationship' | 'finding' | 'observation' | 'verdict' | 'reference_link' | 'event' | 'clock_skew' | 'course_of_action' | 'indicator';
export type Problem = 'no_evidence' | 'cycle' | 'rejected' | 'proposed';
export type SupportState = 'supported' | 'unsupported' | 'refuted';
}
}
namespace Graph {
export type ReviewFilter = 'accepted' | 'include_proposed';
}
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
namespace Imports {
export type ImportListFilter = 'queued' | 'running' | 'succeeded' | 'failed' | 'rolled_back';
export type ImportRunStatus = 'queued' | 'running' | 'succeeded' | 'failed';
export type Outcome = 'created' | 'matched';
export type RecordType = 'observation' | 'relationship' | 'event' | 'finding' | 'verdict' | 'clock_skew' | 'reference_link' | 'course_of_action' | 'indicator';
}
namespace Incidents {
export type IncidentStatus = 'open' | 'contained' | 'eradicated' | 'recovered' | 'closed';
export type Role = 'viewer' | 'analyst' | 'lead';
}
namespace Indicators {
export type IndicatorRelation = 'based-on' | 'indicates';
export type IndicatorType = 'anomalous-activity' | 'anonymization' | 'benign' | 'compromised' | 'malicious-activity' | 'attribution' | 'unknown';
export type PatternType = 'stix' | 'pcre' | 'sigma' | 'yara' | 'snort' | 'suricata';
export type Tactic = 'reconnaissance' | 'resource-development' | 'initial-access' | 'execution' | 'persistence' | 'privilege-escalation' | 'defense-evasion' | 'credential-access' | 'discovery' | 'lateral-movement' | 'collection' | 'command-and-control' | 'exfiltration' | 'impact';
export type Validity = 'current' | 'expired';
}
namespace Models {
export type PrincipalKind = 'human' | 'agent';
}
namespace Observations {
export type InfrastructureType = 'amplification' | 'anonymization' | 'botnet' | 'command-and-control' | 'control' | 'exfiltration' | 'hosting-malware' | 'hosting-target-lists' | 'phishing' | 'reconnaissance' | 'staging' | 'undefined';
export type Kind = 'host' | 'ip_address' | 'domain_name' | 'network' | 'service' | 'file' | 'user_account' | 'identity' | 'threat_actor' | 'exposure' | 'software' | 'mutex' | 'x509_certificate' | 'registry_key' | 'url' | 'email_address' | 'email_message' | 'autonomous_system' | 'network_traffic' | 'process';
export type RelationshipType = 'resolves-to' | 'belongs-to' | 'communicates-with' | 'assigned-to' | 'found-on' | 'installed-on' | 'owns' | 'logged-on-to' | 'authenticated-as' | 'member-of' | 'affects' | 'attributed-to' | 'uses' | 'targets' | 'exploits' | 'compromises' | 'derived-from' | 'duplicate-of' | 'related-to' | 'drops' | 'downloads' | 'delivers' | 'beacons-to' | 'exfiltrates-to' | 'variant-of' | 'impersonates';
export type VerdictValue = 'malicious' | 'suspicious' | 'benign' | 'unknown';
namespace Merge {
export type FieldState = 'identical' | 'survivor_only' | 'absorbed_only' | 'conflict';
export type Resolution = 'survivor' | 'absorbed' | 'both';
}
}
namespace Records {
export type AuditAction = 'created' | 'updated' | 'deleted';
export type Confidence = 'none' | 'low' | 'med' | 'high';
export type Pap = 'CLEAR' | 'GREEN' | 'AMBER' | 'RED';
export type ReviewState = 'proposed' | 'accepted' | 'rejected';
export type Tlp = 'CLEAR' | 'GREEN' | 'AMBER' | 'AMBER+STRICT' | 'RED';
}
namespace ReferenceData {
export type ImportStatus = 'queued' | 'running' | 'succeeded' | 'failed';
export type LinkSource = 'observation' | 'event' | 'finding';
export type LinkType = 'attributed-to' | 'targets' | 'uses' | 'sample-of';
export type ProposalAction = 'create' | 'edit';
export type ProposalState = 'proposed' | 'accepted' | 'rejected';
export type RefKind = 'threat_actor' | 'intrusion_set' | 'attack_pattern' | 'vulnerability' | 'malware' | 'tool';
export type RelationType = 'uses' | 'attributed-to' | 'variant-of';
namespace Sources {
export type ReferenceSource = 'attack' | 'kev' | 'stix';
}
}
namespace Reports {
export type ReportFormat = 'markdown' | 'pdf';
export type ReportStatus = 'draft' | 'approved';
namespace Selection {
export type EventsLayout = 'table' | 'grouped';
export type EventsMode = 'highlighted' | 'all';
export type QuickSelectKind = 'tag' | 'saved_filter';
export type ReportSection = 'findings' | 'events' | 'indicators' | 'actions_taken' | 'outstanding_actions';
}
}
namespace Retention {
export type PurgeState = 'not_yet' | 'eligible' | 'purged';
export type RetentionYears = 1 | 2 | 3 | 5;
}
namespace Review {
export type ReviewKind = 'finding' | 'relationship' | 'verdict' | 'reference_link' | 'observation' | 'event' | 'clock_skew' | 'course_of_action' | 'indicator';
}
namespace Search {
export type HitKind = 'observation' | 'relationship' | 'finding' | 'event' | 'verdict' | 'evidence' | 'import' | 'reference_link' | 'clock_skew' | 'indicator' | 'action' | 'tag';
}
namespace Tags {
export type TagColour = 'red' | 'orange' | 'amber' | 'green' | 'teal' | 'blue' | 'purple' | 'pink';
export type TagScope = 'system' | 'incident';
export type Taggable = 'event' | 'observation' | 'finding' | 'indicator' | 'course_of_action' | 'relationship' | 'verdict' | 'reference_link' | 'evidence' | 'clock_skew';
}
namespace Timeline {
export type ActorSide = 'attacker' | 'responder' | 'other' | 'unknown';
export type CitationFilter = 'all' | 'cites' | 'without';
export type EventBasis = 'measured' | 'inferred' | 'assumed' | 'owner-stated' | 'unresolved';
export type EventKind = 'authentication' | 'execution' | 'network' | 'file' | 'other' | 'incident_status';
export type EventLinkRole = 'source' | 'target' | 'involved';
export type ExportFormat = 'csv' | 'json' | 'pdf' | 'stix';
export type ExportStatus = 'queued' | 'running' | 'succeeded' | 'failed';
export type Precision = 'second' | 'minute' | 'hour' | 'day';
}
}
