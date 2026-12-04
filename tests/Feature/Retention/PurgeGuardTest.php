<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Retention\IncidentTables;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ObservationScene;

/** Tables that hold no Incident's rows. A new table must be listed here or be reachable by Purge. */
const NOT_INCIDENT_DATA = [
    'incident_tombstones',
    'migrations',
    'oauth_access_tokens',
    'oauth_auth_codes',
    'oauth_clients',
    'oauth_device_codes',
    'oauth_refresh_tokens',
    'principals',
    'reference_imports',
    'reference_items',
    'reference_proposals',
    'reference_relations',
    'system_settings',
];

it('fails when a table is neither purged nor classified as holding no Incident data', function (): void {
    $purged = array_map(static fn ($t): string => $t->table, app(IncidentTables::class)->ordered());
    $all = array_map(static fn (object $r): string => (string) $r->tablename, DB::select("select tablename from pg_tables where schemaname = 'public'"));

    expect(array_values(array_diff($all, $purged, NOT_INCIDENT_DATA)))->toBe([])
        ->and(array_values(array_intersect($purged, NOT_INCIDENT_DATA)))->toBe([])
        ->and($purged)->toContain('incidents', 'evidence', 'custody_entries', 'audit_log');
});

it('lets rows be deleted only for the Incident the transaction names, once its tombstone exists', function (): void {
    ObservationScene::make();
    ObservationScene::evidence();
    $incident = (string) DB::table('incidents')->value('id');
    $audit = fn (): int => DB::table('audit_log')->where('incident_id', $incident)->count();
    $attempt = static function (string $sql): void {
        DB::transaction(static fn () => DB::unprepared($sql));
    };
    $deleteAudit = "delete from audit_log where incident_id = '{$incident}'";

    expect(fn () => $attempt($deleteAudit))->toThrow(QueryException::class, 'append-only');
    expect(fn () => $attempt("select set_config('imladris.purging', '{$incident}', true); {$deleteAudit}"))->toThrow(QueryException::class, 'append-only');
    expect(fn () => $attempt("delete from evidence where incident_id = '{$incident}'"))->toThrow(QueryException::class, 'immutable');
    expect(fn () => $attempt('truncate audit_log'))->toThrow(QueryException::class);
    expect($audit())->toBeGreaterThan(0);

    $admin = Principal::factory()->admin()->create();
    DB::table('incident_tombstones')->insert([
        'id' => (string) Illuminate\Support\Str::uuid(), 'incident_id' => $incident, 'code' => 'INC-0001', 'title' => 't', 'opened_at' => now(), 'closed_at' => now(),
        'retention_years' => 2, 'retention_set_by' => $admin->id, 'expires_at' => now(), 'purged_at' => now(), 'purged_by' => $admin->id,
        'manifest' => '[]', 'manifest_sha256' => str_repeat('a', 64), 'storage_keys' => '[]',
    ]);
    $other = (string) Illuminate\Support\Str::uuid();

    expect(fn () => $attempt("select set_config('imladris.purging', '{$other}', true); {$deleteAudit}"))->toThrow(QueryException::class, 'append-only');
    expect($audit())->toBeGreaterThan(0);

    DB::transaction(static function () use ($incident, $deleteAudit): void {
        DB::statement("select set_config('imladris.purging', '{$incident}', true)");
        DB::statement($deleteAudit);
        DB::statement("select set_config('imladris.purging', '', true)");
    });
    expect($audit())->toBe(0);
});

it('keeps a tombstone permanent apart from stamping when the bytes were removed', function (): void {
    $admin = Principal::factory()->admin()->create();
    $id = (string) Illuminate\Support\Str::uuid();
    DB::table('incident_tombstones')->insert([
        'id' => $id, 'incident_id' => (string) Illuminate\Support\Str::uuid(), 'code' => 'INC-0001', 'title' => 't', 'opened_at' => now(), 'closed_at' => now(),
        'retention_years' => 2, 'retention_set_by' => $admin->id, 'expires_at' => now(), 'purged_at' => now(), 'purged_by' => $admin->id,
        'manifest' => '[]', 'manifest_sha256' => str_repeat('a', 64), 'storage_keys' => '[]',
    ]);
    $attempt = static function (string $sql): void {
        DB::transaction(static fn () => DB::unprepared($sql));
    };

    expect(fn () => $attempt("update incident_tombstones set title = 'x'"))->toThrow(QueryException::class, 'permanent');
    expect(fn () => $attempt('delete from incident_tombstones'))->toThrow(QueryException::class, 'permanent');
    expect(fn () => $attempt('truncate incident_tombstones'))->toThrow(QueryException::class, 'permanent');
    $attempt('update incident_tombstones set blobs_removed_at = now()');
    expect(fn () => $attempt('update incident_tombstones set blobs_removed_at = null'))->toThrow(QueryException::class, 'permanent');
});
