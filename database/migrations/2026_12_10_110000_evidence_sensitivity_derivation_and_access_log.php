<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evidence_items', function (Blueprint $table): void {
            $table->string('sensitivity')->default('standard');
            $table->foreignUuid('derived_from_evidence_item_id')->nullable()->constrained('evidence_items');
            $table->index('derived_from_evidence_item_id');
        });
        DB::statement("alter table evidence_items add constraint evidence_items_sensitivity check (sensitivity in ('standard', 'restricted'))");
        DB::statement('alter table evidence_items add constraint evidence_items_not_own_source check (derived_from_evidence_item_id is distinct from id)');

        Schema::create('evidence_access_log', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('evidence_item_id')->constrained('evidence_items');
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->string('requested');
            $table->string('served');
            $table->unsignedBigInteger('bytes_served');
            $table->timestamp('occurred_at');

            $table->index(['evidence_item_id', 'occurred_at']);
        });

        DB::unprepared(<<<'SQL'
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

            create or replace function evidence_access_log_insert_only() returns trigger language plpgsql as $$
            begin
                raise exception 'evidence_access_log is insert-only' using errcode = 'restrict_violation';
            end $$;

            create trigger evidence_access_log_no_change before update or delete or truncate on evidence_access_log
                for each statement execute function evidence_access_log_insert_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_access_log');
        DB::statement('drop function if exists evidence_access_log_insert_only()');
        DB::unprepared(<<<'SQL'
            create or replace function evidence_items_keep_provenance() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'evidence_items rows are never deleted' using errcode = 'restrict_violation';
                end if;
                if (new.id, new.reference_number, new.incident_id, new.registered_by, new.source, new.original_path, new.collector,
                    new.acquired_at, new.claimed_sha256, new.claimed_size, new.source_uri, new.created_at)
                    is distinct from
                   (old.id, old.reference_number, old.incident_id, old.registered_by, old.source, old.original_path, old.collector,
                    old.acquired_at, old.claimed_sha256, old.claimed_size, old.source_uri, old.created_at) then
                    raise exception 'evidence_items provenance never changes' using errcode = 'restrict_violation';
                end if;
                return new;
            end $$;
            SQL);
        Schema::table('evidence_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('derived_from_evidence_item_id');
            $table->dropColumn('sensitivity');
        });
    }
};
