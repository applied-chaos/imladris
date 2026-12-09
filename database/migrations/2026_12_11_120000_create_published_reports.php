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
        // What stakeholders were told, as it was told (ADR 0041). Insert-only. `content` is the exact JSON text the digest covers
        // (text, not jsonb, which would reorder keys); `markdown` is the exact Markdown shown, with its own digest. A republish of
        // identical content for the same as-of time is the same row, so `digest` is unique within an Incident.
        Schema::create('published_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->timestampTz('as_of', 6);
            $table->text('content');
            $table->text('markdown');
            $table->char('digest', 64);
            $table->char('markdown_digest', 64);
            $table->foreignUuid('author_id')->constrained('principals');
            $table->timestampTz('published_at', 6);

            $table->unique(['incident_id', 'digest']);
            $table->index(['incident_id', 'published_at']);
        });

        DB::unprepared(<<<'SQL'
            create trigger published_reports_no_change before update or delete on published_reports
                for each row execute function revision_rows_append_only();
            create trigger published_reports_no_truncate before truncate on published_reports
                for each statement execute function revision_rows_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('published_reports');
    }
};
