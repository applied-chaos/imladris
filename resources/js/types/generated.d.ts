declare namespace App {
namespace Accounts {
export type AvatarChoice = 'provider' | 'upload' | 'none';
export type AvatarSource = 'provider' | 'upload';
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
export type ErrorData = {
message: string,
code: string,
errors: Record<string, string[]> | null,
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
export type PrincipalData = {
id: string,
username: string,
display_name: string,
is_admin: boolean,
avatar_url: string | null,
};
export type ReverbClientData = {
key: string,
host: string,
port: number,
scheme: string,
};
export type StaleAllowlistEntry = {
message: string,
current: App.Data.AllowlistEntryData,
code: string,
};
}
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
namespace References {
export type ReferenceType = 'INC' | 'EVD' | 'OBS' | 'AST';
}
}
