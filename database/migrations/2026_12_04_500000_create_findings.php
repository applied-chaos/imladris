<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('findings', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->bigInteger('position')->generatedAs()->always();
            $table->string('code');
            $table->string('statement', 300);
            $table->text('narrative')->default('');
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->string('review_state');

            $table->unique(['incident_id', 'code']);
        });

        Schema::create('finding_citations', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('finding_id')->constrained('findings');
            $table->string('target_type');
            $table->uuid('target_id');
            $table->string('stance');
            $table->string('locator')->default('');
            $table->text('excerpt')->default('');

            $table->index('finding_id');
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finding_citations');
        Schema::dropIfExists('findings');
    }
};
