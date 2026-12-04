declare namespace App {
namespace Agents {
export type AgentTokenStatus = 'active' | 'revoked' | 'expired';
}
namespace Data {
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
export type AuditEntryData = {
sequence: number,
occurred_at: string,
author: string,
entity_type: string,
action: string,
before: Record<string, unknown> | null,
after: Record<string, unknown> | null,
};
export type CustodyEntryData = {
number: number,
occurred_at: string,
action: App.Evidence.CustodyAction,
by: string,
detail: string,
hash_verified: boolean,
};
export type EvidenceData = {
code: string,
title: string,
type: App.Evidence.EvidenceType,
description: string,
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
export type IncidentCounts = {
members: number,
};
export type IncidentData = {
code: string,
title: string,
summary: string,
status: App.Incidents.IncidentStatus,
your_role: App.Incidents.Role,
default_tlp: App.Records.Tlp,
default_pap: App.Records.Pap,
version: number,
created_at: string,
last_activity_at: string,
counts: App.Data.IncidentCounts,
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
};
export type MultipartUploadData = {
evidence: App.Data.EvidenceData,
upload_id: string,
part_bytes: number,
parts: App.Evidence.UploadPart[],
};
export type PreviewData = {
filename: string | null,
start: number,
lines: string[],
total_lines: number,
};
export type PrincipalData = {
id: string,
kind: App.Models.PrincipalKind,
username: string,
display_name: string,
is_admin: boolean,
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
export type ReferenceCountsData = {
threat_actor: number,
intrusion_set: number,
attack_pattern: number,
vulnerability: number,
};
export type ReferenceDetailData = {
code: string,
kind: App.ReferenceData.RefKind,
name: string,
external_id: string | null,
description: string,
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
attributes: Record<string, unknown>,
version: number,
updated_at: string,
attack_patterns: number,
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
export type RestrictedEvidenceData = {
view: 'restricted',
code: string,
sha256: string,
size_bytes: number,
collected_at: string,
collected_by: string,
supersedes: string | null,
superseded_by: string[],
redacted_from: string | null,
redacted_copies: string[],
custody_entries: number,
leads: string[],
named_members: string[],
};
export type SettingsData = {
default_tlp: App.Records.Tlp,
default_pap: App.Records.Pap,
version: number,
};
export type StaleAgentToken = {
message: string,
current: App.Data.AgentTokenData,
};
export type StaleIncident = {
message: string,
current: App.Data.IncidentData,
};
export type StaleMember = {
message: string,
current: App.Data.MemberData,
};
export type StaleProposal = {
message: string,
current: App.Data.ProposalData,
};
export type StaleReference = {
message: string,
current: App.Data.ReferenceItemData,
};
export type StaleSettings = {
message: string,
current: App.Data.SettingsData,
};
export type UploadPolicyData = {
path: App.Evidence.UploadPath,
threshold_bytes: number,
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
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
namespace Incidents {
export type IncidentStatus = 'open' | 'contained' | 'eradicated' | 'recovered' | 'closed';
export type Role = 'viewer' | 'analyst' | 'lead';
}
namespace Models {
export type PrincipalKind = 'human' | 'agent';
}
namespace Records {
export type Pap = 'CLEAR' | 'GREEN' | 'AMBER' | 'RED';
export type ReviewState = 'proposed' | 'accepted' | 'rejected';
export type Tlp = 'CLEAR' | 'GREEN' | 'AMBER' | 'AMBER+STRICT' | 'RED';
}
namespace ReferenceData {
export type ImportStatus = 'queued' | 'running' | 'succeeded' | 'failed';
export type ProposalAction = 'create' | 'edit';
export type ProposalState = 'proposed' | 'accepted' | 'rejected';
export type RefKind = 'threat_actor' | 'intrusion_set' | 'attack_pattern' | 'vulnerability';
export type RelationType = 'uses' | 'attributed-to';
}
}
