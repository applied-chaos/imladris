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
        Schema::create('verdicts', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->foreignUuid('observation_id')->constrained('observations');
            $table->string('verdict');
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->string('review_state');

            $table->unique(['incident_id', 'code']);
            $table->index('observation_id');
        });

        // The source is polymorphic (Observation now, Finding and Event later), so it has no foreign key.
        Schema::create('reference_links', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->string('type');
            $table->string('source_type');
            $table->uuid('source_id');
            $table->foreignUuid('reference_id')->constrained('reference_items');
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->text('description')->default('');
            $table->string('review_state');

            $table->unique(['incident_id', 'code']);
            $table->index(['source_type', 'source_id']);
            $table->index('reference_id');
        });
        DB::statement('create unique index reference_links_live on reference_links (incident_id, type, source_type, source_id, reference_id) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_links');
        Schema::dropIfExists('verdicts');
    }
};
