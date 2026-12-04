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
        Schema::create('observations', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->bigInteger('position')->generatedAs()->always();
            $table->string('kind');
            $table->string('code');
            $table->string('natural_key');
            $table->string('name');
            $table->jsonb('details');
            $table->string('review_state');
            $table->uuid('host_id')->nullable();
            $table->uuid('target_id')->nullable();
            $table->uuid('merged_into_id')->nullable();

            $table->unique(['incident_id', 'code']);
            $table->index(['incident_id', 'kind']);
            $table->index('host_id');
            $table->index('target_id');
        });

        Schema::table('observations', function (Blueprint $table): void {
            $table->foreign('host_id')->references('id')->on('observations');
            $table->foreign('target_id')->references('id')->on('observations');
            $table->foreign('merged_into_id')->references('id')->on('observations');
        });

        // ADR 0001: a natural key is recorded once per Incident. Merge tombstones keep their key but may not hold it.
        DB::statement('create unique index observations_live_key on observations (incident_id, kind, natural_key) where deleted_at is null and merged_into_id is null');

        Schema::create('relationships', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->string('type');
            $table->foreignUuid('source_id')->constrained('observations');
            $table->foreignUuid('target_id')->constrained('observations');
            $table->timestampTz('start_time')->nullable();
            $table->timestampTz('stop_time')->nullable();
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->text('description')->default('');
            $table->string('review_state');

            $table->unique(['incident_id', 'code']);
            $table->index('source_id');
            $table->index('target_id');
        });

        Schema::create('citations', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('claim_type');
            $table->uuid('claim_id');
            $table->foreignUuid('evidence_id')->constrained('evidence');
            $table->string('stance');
            $table->string('locator')->default('');
            $table->text('excerpt')->default('');

            $table->index(['claim_type', 'claim_id']);
            $table->index('evidence_id');
        });

        Schema::create('observation_merges', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->bigInteger('position')->generatedAs()->always();
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('survivor_id')->constrained('observations');
            $table->foreignUuid('absorbed_id')->constrained('observations');
            $table->foreignUuid('duplicate_of_id')->constrained('relationships');
            $table->jsonb('changed');
            $table->jsonb('moved');
            $table->timestampTz('reversed_at')->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('principals');

            $table->index('survivor_id');
            $table->index('absorbed_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observation_merges');
        Schema::dropIfExists('citations');
        Schema::dropIfExists('relationships');
        Schema::dropIfExists('observations');
    }
};
