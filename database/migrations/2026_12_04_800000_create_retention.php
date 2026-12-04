<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table): void {
            $table->smallInteger('default_retention_years')->default(2);
        });
        DB::statement('alter table system_settings add constraint system_settings_retention_years check (default_retention_years in (1, 2, 3, 5))');

        Schema::create('retention_periods', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->smallInteger('years');
            $table->timestampTz('closed_at');
            $table->timestampTz('expires_at');
        });
        DB::statement('alter table retention_periods add constraint retention_periods_years check (years in (1, 2, 3, 5))');
        DB::statement('create unique index retention_periods_live_unique on retention_periods (incident_id) where deleted_at is null');

        // No foreign key to incidents: the Incident row is gone once the tombstone is the only thing left.
        Schema::create('incident_tombstones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('incident_id')->unique();
            $table->string('code')->unique();
            $table->string('title');
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at');
            $table->smallInteger('retention_years');
            $table->foreignUuid('retention_set_by')->constrained('principals');
            $table->timestampTz('expires_at');
            $table->timestampTz('purged_at');
            $table->foreignUuid('purged_by')->constrained('principals');
            $table->jsonb('manifest');
            $table->string('manifest_sha256', 64);
            $table->jsonb('storage_keys');
            $table->timestampTz('blobs_removed_at')->nullable();
        });
        DB::statement("alter table incident_tombstones add constraint incident_tombstones_digest check (manifest_sha256 ~ '^[0-9a-f]{64}\$')");

        DB::unprepared(<<<'SQL'
            create or replace function incident_tombstone_permanent() returns trigger language plpgsql as $$
            begin
                if tg_op = 'UPDATE'
                   and (to_jsonb(new) - 'blobs_removed_at') = (to_jsonb(old) - 'blobs_removed_at')
                   and old.blobs_removed_at is null then
                    return new;
                end if;
                raise exception 'incident_tombstones is permanent' using errcode = 'restrict_violation';
            end $$;
            create trigger incident_tombstones_no_change before update or delete on incident_tombstones
                for each row execute function incident_tombstone_permanent();
            create trigger incident_tombstones_no_truncate before truncate on incident_tombstones
                for each statement execute function incident_tombstone_permanent();

            -- ADR 0010: a DELETE passes only for the Incident named by the transaction setting, and only once its tombstone exists.
            create or replace function purge_allowed(target uuid) returns boolean language sql stable as $$
                select target is not null
                    and target::text = current_setting('imladris.purging', true)
                    and exists (select 1 from incident_tombstones t where t.incident_id = target)
            $$;

            create or replace function audit_log_append_only() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if purge_allowed(old.incident_id) then
                        return old;
                    end if;
                end if;
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end $$;

            create or replace function evidence_immutable() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if purge_allowed(old.incident_id) then
                        return old;
                    end if;
                end if;
                if tg_op = 'DELETE' or old.status <> 'pending' then
                    raise exception 'evidence is immutable' using errcode = 'restrict_violation';
                end if;
                return new;
            end $$;

            create or replace function custody_entries_append_only() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if purge_allowed((select e.incident_id from evidence e where e.id = old.evidence_id)) then
                        return old;
                    end if;
                end if;
                raise exception 'custody_entries is append-only' using errcode = 'restrict_violation';
            end $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function audit_log_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end $$;
            create or replace function evidence_immutable() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' or old.status <> 'pending' then
                    raise exception 'evidence is immutable' using errcode = 'restrict_violation';
                end if;
                return new;
            end $$;
            create or replace function custody_entries_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'custody_entries is append-only' using errcode = 'restrict_violation';
            end $$;
            SQL);
        DB::statement("drop function if exists purge_allowed(uuid)");
        Schema::dropIfExists('incident_tombstones');
        DB::statement('drop function if exists incident_tombstone_permanent()');
        Schema::dropIfExists('retention_periods');
        Schema::table('system_settings', function (Blueprint $table): void {
            $table->dropColumn('default_retention_years');
        });
    }
};
