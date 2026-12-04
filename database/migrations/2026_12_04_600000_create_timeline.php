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
        Schema::create('events', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->bigInteger('position')->generatedAs()->always();
            $table->string('code');
            $table->string('kind');
            $table->string('description', 2000);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->string('precision');
            $table->string('original_timestamp', 200)->default('');
            $table->string('source_zone')->default('UTC');
            $table->string('review_state');
            $table->unsignedInteger('link_revision')->default(0);

            $table->unique(['incident_id', 'code']);
            $table->index(['incident_id', 'starts_at']);
        });
        DB::statement('alter table events add constraint events_range check (ends_at is null or ends_at >= starts_at)');

        Schema::create('event_links', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('event_id')->constrained('events');
            $table->foreignUuid('observation_id')->constrained('observations');

            $table->index('observation_id');
        });
        DB::statement('create unique index event_links_live on event_links (event_id, observation_id) where deleted_at is null');

        Schema::create('clock_skews', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->foreignUuid('host_id')->constrained('observations');
            $table->integer('offset_seconds');
            $table->string('note', 1000)->default('');
            $table->string('review_state');

            $table->unique(['incident_id', 'code']);
        });
        DB::statement('create unique index clock_skews_live_host on clock_skews (host_id) where deleted_at is null');

        Schema::create('saved_filters', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('name', 100);
            $table->jsonb('filters');
            $table->jsonb('columns');
        });
        DB::statement('create unique index saved_filters_live_name on saved_filters (incident_id, lower(name)) where deleted_at is null');

        Schema::create('timeline_exports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('format');
            $table->string('status');
            $table->jsonb('filters');
            $table->jsonb('columns');
            $table->jsonb('options');
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('event_count')->nullable();
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->index(['incident_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timeline_exports');
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('clock_skews');
        Schema::dropIfExists('event_links');
        Schema::dropIfExists('events');
    }
};
