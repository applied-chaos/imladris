<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Models\Principal;
use App\Retention\IncidentTables;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ObservationScene;

/** Tables that hold no Incident's rows. A new table must be listed here or be reachable by Purge. */
const NOT_INCIDENT_DATA = [
    'allowlist_entries',
    'categories',
    'incident_tombstones',
    'migrations',
    'nvd_feeds',
    'nvd_item_totals',
    'nvd_mirror',
    'nvd_mirror_runs',
    'oauth_access_tokens',
    'oauth_auth_codes',
    'oauth_clients',
    'oauth_device_codes',
    'oauth_refresh_tokens',
    'principal_identities',
    'principals',
    'reference_imports',
    'reference_items',
    'reference_proposals',
    'reference_relations',
    'system_settings',
];

it('fails when a table is neither purged nor classified as holding no Incident data', function (): void {
    $purged = array_map(static fn ($t): string => $t->table, app(IncidentTables::class)->ordered());
    $all = [];
    foreach (DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename') as $table) {
        assert(is_string($table));
        $all[] = $table;
    }

    expect(array_values(array_diff($all, $purged, NOT_INCIDENT_DATA)))->toBe([])
        ->and(array_values(array_intersect($purged, NOT_INCIDENT_DATA)))->toBe([])
        ->and($purged)->toContain('incidents', 'evidence', 'custody_entries', 'audit_log');
});

/** Runs `$statement` in a nested transaction with the purge setting at `$purging`. */
function underSetting(string $purging, Closure $statement): void
{
    DB::transaction(static function () use ($purging, $statement): void {
        DB::select("select set_config('imladris.purging', ?, true)", [$purging]);
        $statement();
    });
}

function tombstoneFor(string $incident, string $adminId): void
{
    DB::table('incident_tombstones')->insert([
        'id' => (string) Str::uuid(), 'incident_id' => $incident, 'code' => 'INC-0001', 'title' => 't', 'opened_at' => now(), 'closed_at' => now(),
        'retention_years' => 2, 'retention_set_by' => $adminId, 'expires_at' => now(), 'purged_at' => now(), 'purged_by' => $adminId,
        'manifest' => '[]', 'manifest_sha256' => str_repeat('a', 64), 'storage_keys' => '[]',
    ]);
}

it('lets rows be deleted only for the Incident the transaction names, once its tombstone exists', function (): void {
    ObservationScene::make();
    ObservationScene::evidence();
    $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail()->id;
    $audit = static fn (): int => DB::table('audit_log')->where('incident_id', $incident)->count();
    $deleteAudit = static fn (): int => DB::delete('delete from audit_log where incident_id = ?', [$incident]);
    $deleteEvidence = static fn (): int => DB::delete('delete from evidence where incident_id = ?', [$incident]);

    expect(fn () => underSetting('', $deleteAudit))->toThrow(QueryException::class, 'append-only');
    expect(fn () => underSetting($incident, $deleteAudit))->toThrow(QueryException::class, 'append-only');
    expect(fn () => underSetting($incident, $deleteEvidence))->toThrow(QueryException::class, 'immutable');
    expect(fn () => underSetting($incident, static fn () => DB::statement('truncate audit_log')))->toThrow(QueryException::class);
    expect($audit())->toBeGreaterThan(0);

    tombstoneFor($incident, Principal::factory()->admin()->create()->id);

    expect(fn () => underSetting((string) Str::uuid(), $deleteAudit))->toThrow(QueryException::class, 'append-only');
    expect(fn () => underSetting('', $deleteAudit))->toThrow(QueryException::class, 'append-only');
    expect($audit())->toBeGreaterThan(0);

    underSetting($incident, $deleteAudit);
    expect($audit())->toBe(0);
});

it('keeps a tombstone permanent apart from stamping when the bytes were removed', function (): void {
    tombstoneFor((string) Str::uuid(), Principal::factory()->admin()->create()->id);
    $change = static fn (Closure $statement): Closure => static function () use ($statement): void {
        DB::transaction(static function () use ($statement): void {
            $statement();
        });
    };

    expect($change(static fn () => DB::update("update incident_tombstones set title = 'x'")))->toThrow(QueryException::class, 'permanent');
    expect($change(static fn () => DB::delete('delete from incident_tombstones')))->toThrow(QueryException::class, 'permanent');
    expect($change(static fn () => DB::statement('truncate incident_tombstones')))->toThrow(QueryException::class, 'permanent');
    DB::update('update incident_tombstones set blobs_removed_at = now()');
    expect($change(static fn () => DB::update('update incident_tombstones set blobs_removed_at = null')))->toThrow(QueryException::class, 'permanent');
});
