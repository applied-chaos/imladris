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
        // A retraction sits beside its Observation, which stays unchanged and keeps counting for dedupe (ADR 0045).
        Schema::create('observation_retractions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('observation_id')->unique()->constrained('observations');
            $table->foreignUuid('replaced_by_id')->nullable()->constrained('observations');
            $table->text('reason');
            $table->foreignUuid('retracted_by')->constrained('principals');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->timestampTz('retracted_at');

            $table->index('replaced_by_id');
        });
        DB::statement("alter table observation_retractions add constraint observation_retractions_reason check (btrim(reason) <> '')");
        DB::statement('alter table observation_retractions add constraint observation_retractions_not_itself check (replaced_by_id is null or replaced_by_id <> observation_id)');
        DB::unprepared(<<<'SQL'
            create or replace function observation_retractions_immutable() returns trigger language plpgsql as $$
            begin
                raise exception 'observation_retractions are immutable' using errcode = 'restrict_violation';
            end $$;
            create trigger observation_retractions_no_change before update or delete on observation_retractions
                for each row execute function observation_retractions_immutable();
            SQL);

        // A correction is a revisable, audited Record about one source's clock (ADR 0046); stored times never change.
        Schema::create('clock_skew_corrections', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('entity_id')->nullable()->constrained('entities');
            $table->foreignUuid('evidence_item_id')->nullable()->constrained('evidence_items');
            $table->integer('offset_seconds');
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until');
            $table->text('rationale');

            $table->index(['incident_id', 'deleted_at']);
        });
        DB::statement('alter table clock_skew_corrections add constraint clock_skew_one_source check ((entity_id is null) <> (evidence_item_id is null))');
        DB::statement('alter table clock_skew_corrections add constraint clock_skew_window check (valid_from < valid_until)');
        DB::statement('alter table clock_skew_corrections add constraint clock_skew_offset check (offset_seconds <> 0)');
        DB::statement("alter table clock_skew_corrections add constraint clock_skew_rationale check (btrim(rationale) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('clock_skew_corrections');
        Schema::dropIfExists('observation_retractions');
        DB::statement('drop function if exists observation_retractions_immutable()');
    }
};
