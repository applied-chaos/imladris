<?php

declare(strict_types=1);

use App\References\ReferenceColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_objects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('sha256', 64)->unique();
            $table->unsignedBigInteger('size');
            $table->string('key');
            $table->timestamp('created_at');
        });

        Schema::create('evidence_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('registered_by')->constrained('principals');
            // Acquisition provenance: set once at registration.
            $table->string('source');
            $table->string('original_path');
            $table->string('collector');
            $table->timestamp('acquired_at');
            $table->char('claimed_sha256', 64);
            $table->unsignedBigInteger('claimed_size');
            $table->string('source_uri')->nullable();
            // Intake progress: the only columns that change.
            $table->string('state');
            $table->string('upload_id')->nullable();
            $table->unsignedBigInteger('part_size')->nullable();
            $table->foreignUuid('evidence_object_id')->nullable()->constrained('evidence_objects');
            $table->char('actual_sha256', 64)->nullable();
            $table->unsignedBigInteger('actual_size')->nullable();
            $table->text('failure')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('updated_at');

            $table->index(['incident_id', 'reference_number']);
            $table->index('evidence_object_id');
        });
        DB::statement("alter table evidence_items add constraint evidence_items_state check (state in ('registered', 'uploading', 'verifying', 'stored', 'failed'))");
        DB::statement('alter table evidence_items add constraint evidence_items_digests_lower check (claimed_sha256 = lower(claimed_sha256) and actual_sha256 = lower(actual_sha256))');

        DB::unprepared(<<<'SQL'
            create or replace function evidence_objects_insert_only() returns trigger language plpgsql as $$
            begin
                raise exception 'evidence_objects is insert-only' using errcode = 'restrict_violation';
            end $$;

            create trigger evidence_objects_no_change before update or delete on evidence_objects
                for each row execute function evidence_objects_insert_only();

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

            create trigger evidence_items_keep_provenance before update or delete on evidence_items
                for each row execute function evidence_items_keep_provenance();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_items');
        Schema::dropIfExists('evidence_objects');
        DB::statement('drop function if exists evidence_items_keep_provenance()');
        DB::statement('drop function if exists evidence_objects_insert_only()');
    }
};
