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
export type PrincipalData = {
id: string,
kind: App.Models.PrincipalKind,
username: string,
display_name: string,
is_admin: boolean,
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
export type StaleSettings = {
message: string,
current: App.Data.SettingsData,
};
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
}
