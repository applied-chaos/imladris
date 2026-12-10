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
        // A Purge of Evidence or an Observation leaves Assertions and Published Reports that may quote what went (ADR 0053): each gets an
        // item here until a Reviewer clears it. The author of a row is the Administrator who purged, then the Reviewer who cleared it.
        Schema::create('redaction_reviews', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('subject_type');
            $table->uuid('subject_id');
            $table->string('subject_reference');
            $table->foreignUuid('purge_id')->constrained('purges');
            $table->string('purged_reference');
            $table->timestampTz('cleared_at')->nullable();
            $table->foreignUuid('cleared_by')->nullable()->constrained('principals');
            $table->text('note')->nullable();

            $table->unique(['subject_type', 'subject_id', 'purge_id']);
            $table->index(['incident_id', 'cleared_at']);
        });
        DB::statement("alter table redaction_reviews add constraint redaction_reviews_subject check (subject_type in ('assertion', 'published_report'))");
        DB::statement('alter table redaction_reviews add constraint redaction_reviews_cleared check ((cleared_at is null) = (cleared_by is null))');
    }

    public function down(): void
    {
        Schema::dropIfExists('redaction_reviews');
    }
};
