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
        // A Review judges one Assertion Revision. Insert-only: a later Review supersedes an earlier one, which stays, so the
        // history shows who looked and when (ADR 0043). Disposition and review status are derived from these rows, never stored.
        Schema::create('reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assertion_id');
            $table->uuid('assertion_revision_id');
            $table->string('decision');
            $table->text('rationale');
            $table->foreignUuid('superseded_by_id')->nullable()->constrained('assertions');
            $table->foreignUuid('reviewer_id')->constrained('principals');
            $table->timestampTz('recorded_at');

            $table->foreign(['assertion_id', 'assertion_revision_id'])->references(['record_id', 'id'])->on('assertion_revisions');
            $table->index(['assertion_id', 'recorded_at']);
        });
        DB::statement("alter table reviews add constraint reviews_decision_check check (decision in ('accept', 'dispute', 'refute', 'supersede'))");
        DB::statement("alter table reviews add constraint reviews_rationale_check check (btrim(rationale) <> '')");
        DB::statement("alter table reviews add constraint reviews_superseded_by_check check (superseded_by_id is null or (decision = 'supersede' and superseded_by_id <> assertion_id))");

        DB::unprepared(<<<'SQL'
            create trigger reviews_no_change before update or delete on reviews
                for each row execute function revision_rows_append_only();
            create trigger reviews_no_truncate before truncate on reviews
                for each statement execute function revision_rows_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
