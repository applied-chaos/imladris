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
}
namespace Health {
export type CheckStatus = 'ok' | 'failing';
}
}
