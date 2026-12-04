declare namespace App {
namespace Data {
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
kind: App.Models.PrincipalKind,
username: string,
display_name: string,
is_admin: boolean,
};
}
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
namespace Models {
export type PrincipalKind = 'human' | 'agent';
}
}
