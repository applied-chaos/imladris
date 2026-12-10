<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Purge (ADR 0048) is the only thing that deletes or blanks Incident data. It opens a transaction, sets the transaction-local
// `imladris.purge` setting and unsets it again; each relaxation below honours that setting for exactly one kind of change.
return new class extends Migration
{
    private const string ON = "coalesce(current_setting('imladris.purge', true), '') = 'on'";

    public function up(): void
    {
        // `incident_reference` is text, not an `incident_id` column: these rows outlive the Incident, so no cascade may own them.
        Schema::create('purges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type');
            $table->uuid('subject_id');
            $table->string('subject_reference');
            $table->string('incident_reference');
            $table->text('reason');
            $table->foreignUuid('requested_by')->constrained('principals');
            $table->timestampTz('requested_at');
            $table->timestampTz('completed_at')->nullable();
            $table->text('last_error')->nullable();

            $table->unique(['subject_type', 'subject_id']);
        });
        DB::statement("alter table purges add constraint purges_subject_type check (subject_type in ('incident', 'evidence_item', 'observation'))");
        DB::statement("alter table purges add constraint purges_reason check (btrim(reason) <> '')");

        Schema::create('purge_tombstones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purge_id')->constrained('purges');
            $table->string('record_type');
            $table->uuid('record_id');
            $table->string('reference');
            $table->string('incident_reference');
            // Evidence: the SHA-256 of the bytes (found, else claimed); Observation: its fingerprint; Incident: none.
            $table->char('digest', 64)->nullable();
            $table->foreignUuid('purged_by')->constrained('principals');
            $table->timestampTz('purged_at');
            $table->text('reason');

            $table->unique(['record_type', 'record_id']);
            $table->index('record_id');
        });
        DB::statement("alter table purge_tombstones add constraint purge_tombstones_record_type check (record_type in ('incident', 'evidence_item', 'observation'))");

        Schema::table('observations', function (Blueprint $table): void {
            $table->timestampTz('purged_at')->nullable();
        });
        Schema::table('incidents', function (Blueprint $table): void {
            $table->timestampTz('purged_at')->nullable();
        });
        DB::statement('alter table evidence_items drop constraint evidence_items_state');
        DB::statement("alter table evidence_items add constraint evidence_items_state check (state in ('registered', 'uploading', 'verifying', 'stored', 'failed', 'purged'))");

        $on = self::ON;
        DB::unprepared(<<<SQL
            create or replace function purges_keep_request() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'UPDATE' and (to_jsonb(new) - 'completed_at' - 'last_error') = (to_jsonb(old) - 'completed_at' - 'last_error') then
                    return new;
                end if;
                raise exception 'purges are never deleted and only their progress changes' using errcode = 'restrict_violation';
            end \$\$;
            create trigger purges_no_change before update or delete on purges
                for each row execute function purges_keep_request();
            create trigger purges_no_truncate before truncate on purges
                for each statement execute function purges_keep_request();

            create or replace function purge_tombstones_insert_only() returns trigger language plpgsql as \$\$
            begin
                raise exception 'purge_tombstones is insert-only' using errcode = 'restrict_violation';
            end \$\$;
            create trigger purge_tombstones_no_change before update or delete on purge_tombstones
                for each row execute function purge_tombstones_insert_only();
            create trigger purge_tombstones_no_truncate before truncate on purge_tombstones
                for each statement execute function purge_tombstones_insert_only();

            -- Revision rows, links, Assessments, Reviews and the like: a Purge may delete a row, never change one.
            create or replace function revision_rows_append_only() returns trigger language plpgsql as \$\$
            begin
                if tg_level = 'ROW' and tg_op = 'DELETE' and {$on} then
                    return old;
                end if;
                raise exception 'revision rows are append-only' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function evidence_objects_insert_only() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' and {$on} then
                    return old;
                end if;
                raise exception 'evidence_objects is insert-only' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function evidence_access_log_insert_only() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' and {$on} then
                    return null;
                end if;
                raise exception 'evidence_access_log is insert-only' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function observation_retractions_immutable() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' and {$on} then
                    return old;
                end if;
                raise exception 'observation_retractions are immutable' using errcode = 'restrict_violation';
            end \$\$;

            -- A Purge blanks an Observation's content and stamps it; the rest of the row is what the source said, and stays.
            create or replace function observations_immutable() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'UPDATE' and {$on}
                    and (to_jsonb(new) - 'summary' - 'event' - 'source_fields' - 'purged_at') = (to_jsonb(old) - 'summary' - 'event' - 'source_fields' - 'purged_at') then
                    return new;
                end if;
                raise exception 'observations are immutable' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function observation_evidence_immutable() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' and {$on} then
                    return old;
                end if;
                raise exception 'observation_evidence are immutable' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function observation_entities_immutable() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' and {$on} then
                    return old;
                end if;
                raise exception 'observation_entities are immutable' using errcode = 'restrict_violation';
            end \$\$;

            -- A Purge blanks the descriptive text and ends the Item's intake; provenance that identifies it (digest, time, who) stays.
            create or replace function evidence_items_keep_provenance() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'evidence_items rows are never deleted' using errcode = 'restrict_violation';
                end if;
                if (new.id, new.reference_number, new.incident_id, new.registered_by, new.acquired_at, new.claimed_sha256, new.claimed_size,
                    new.created_at, new.sensitivity, new.derived_from_evidence_item_id)
                    is distinct from
                   (old.id, old.reference_number, old.incident_id, old.registered_by, old.acquired_at, old.claimed_sha256, old.claimed_size,
                    old.created_at, old.sensitivity, old.derived_from_evidence_item_id) then
                    raise exception 'evidence_items provenance never changes' using errcode = 'restrict_violation';
                end if;
                if (new.source, new.original_path, new.collector, new.source_uri)
                    is distinct from (old.source, old.original_path, old.collector, old.source_uri) and not ({$on}) then
                    raise exception 'evidence_items provenance never changes' using errcode = 'restrict_violation';
                end if;
                return new;
            end \$\$;

            -- The one exception to the append-only audit log (ADR 0048): blank before/after on rows about records being purged.
            -- The actor, time, action and subject of every row stay; DELETE and TRUNCATE are never allowed.
            create or replace function audit_log_append_only() returns trigger language plpgsql as \$\$
            begin
                if tg_level = 'ROW' and tg_op = 'UPDATE'
                    and coalesce(current_setting('imladris.audit_clear', true), '') = 'on'
                    and new.before is null and new.after is null
                    and (to_jsonb(new) - 'before' - 'after') = (to_jsonb(old) - 'before' - 'after') then
                    return new;
                end if;
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end \$\$;

            create or replace function purge_audit_content(p_entity_type text, p_entity_ids uuid[]) returns bigint language plpgsql as \$\$
            declare
                cleared bigint;
            begin
                perform set_config('imladris.audit_clear', 'on', true);
                update audit_log set before = null, after = null
                    where entity_type = p_entity_type and entity_id = any (p_entity_ids)
                    and action not like 'purge%' and (before is not null or after is not null);
                get diagnostics cleared = row_count;
                perform set_config('imladris.audit_clear', 'off', true);

                return cleared;
            end \$\$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop function if exists purge_audit_content(text, uuid[]);
            create or replace function audit_log_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end $$;
            create or replace function revision_rows_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'revision rows are append-only' using errcode = 'restrict_violation';
            end $$;
            create or replace function evidence_objects_insert_only() returns trigger language plpgsql as $$
            begin
                raise exception 'evidence_objects is insert-only' using errcode = 'restrict_violation';
            end $$;
            create or replace function evidence_access_log_insert_only() returns trigger language plpgsql as $$
            begin
                raise exception 'evidence_access_log is insert-only' using errcode = 'restrict_violation';
            end $$;
            create or replace function observation_retractions_immutable() returns trigger language plpgsql as $$
            begin
                raise exception 'observation_retractions are immutable' using errcode = 'restrict_violation';
            end $$;
            create or replace function observations_immutable() returns trigger language plpgsql as $$
            begin
                raise exception 'observations are immutable' using errcode = 'restrict_violation';
            end $$;
            create or replace function observation_evidence_immutable() returns trigger language plpgsql as $$
            begin
                raise exception 'observation_evidence are immutable' using errcode = 'restrict_violation';
            end $$;
            create or replace function observation_entities_immutable() returns trigger language plpgsql as $$
            begin
                raise exception 'observation_entities are immutable' using errcode = 'restrict_violation';
            end $$;
            create or replace function evidence_items_keep_provenance() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'evidence_items rows are never deleted' using errcode = 'restrict_violation';
                end if;
                if (new.id, new.reference_number, new.incident_id, new.registered_by, new.source, new.original_path, new.collector,
                    new.acquired_at, new.claimed_sha256, new.claimed_size, new.source_uri, new.created_at,
                    new.sensitivity, new.derived_from_evidence_item_id)
                    is distinct from
                   (old.id, old.reference_number, old.incident_id, old.registered_by, old.source, old.original_path, old.collector,
                    old.acquired_at, old.claimed_sha256, old.claimed_size, old.source_uri, old.created_at,
                    old.sensitivity, old.derived_from_evidence_item_id) then
                    raise exception 'evidence_items provenance never changes' using errcode = 'restrict_violation';
                end if;
                return new;
            end $$;
            SQL);
        DB::statement('alter table evidence_items drop constraint evidence_items_state');
        DB::statement("alter table evidence_items add constraint evidence_items_state check (state in ('registered', 'uploading', 'verifying', 'stored', 'failed'))");
        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropColumn('purged_at');
        });
        Schema::table('observations', function (Blueprint $table): void {
            $table->dropColumn('purged_at');
        });
        Schema::dropIfExists('purge_tombstones');
        Schema::dropIfExists('purges');
        DB::unprepared('drop function if exists purges_keep_request(); drop function if exists purge_tombstones_insert_only();');
    }
};
