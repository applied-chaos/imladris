<?php

declare(strict_types=1);

use App\Revisions\RevisionTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        RevisionTables::create('assertions', 'assertion_revisions');

        // An Assertion belongs to one Incident. `type`, the interval and `withdrawn` are the current Revision's, copied by
        // Assertion::revisionAppended so lists can filter and sort on them; the Revision payload stays the source of truth.
        Schema::table('assertions', function (Blueprint $table): void {
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('type');
            $table->timestampTz('occurred_earliest')->nullable();
            $table->timestampTz('occurred_latest')->nullable();
            $table->boolean('withdrawn')->default(false);

            $table->index(['incident_id', 'occurred_earliest']);
        });

        // The support and contradiction links of each Assertion Revision, derived from its payload when the Revision is
        // written and never changed: a link names the Observation, or the exact Revision of another Assertion, it was made against.
        Schema::create('assertion_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assertion_id');
            $table->uuid('assertion_revision_id');
            $table->string('relation');
            $table->foreignUuid('target_observation_id')->nullable()->constrained('observations');
            $table->uuid('target_assertion_id')->nullable();
            $table->uuid('target_revision_id')->nullable();

            $table->foreign(['assertion_id', 'assertion_revision_id'])->references(['record_id', 'id'])->on('assertion_revisions');
            $table->foreign(['target_assertion_id', 'target_revision_id'])->references(['record_id', 'id'])->on('assertion_revisions');
            $table->unique(['assertion_revision_id', 'target_observation_id']);
            $table->unique(['assertion_revision_id', 'target_assertion_id']);
            $table->index('target_observation_id');
            $table->index('target_assertion_id');
            $table->index('assertion_id');
        });
        DB::statement("alter table assertion_links add constraint assertion_links_relation_check check (relation in ('supports', 'contradicts'))");
        DB::statement('alter table assertion_links add constraint assertion_links_target_check check ((target_observation_id is not null) <> (target_revision_id is not null) and (target_assertion_id is null) = (target_revision_id is null))');

        // An Assessment judges one Revision. Assessments are insert-only: a new one on the same Revision supersedes the older, which stays.
        Schema::create('assessments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assertion_id');
            $table->uuid('assertion_revision_id');
            $table->string('confidence');
            $table->text('rationale');
            $table->string('method');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->timestampTz('recorded_at');

            $table->foreign(['assertion_id', 'assertion_revision_id'])->references(['record_id', 'id'])->on('assertion_revisions');
            $table->index(['assertion_revision_id', 'recorded_at']);
        });
        DB::statement("alter table assessments add constraint assessments_confidence_check check (confidence in ('unknown', 'low', 'medium', 'high'))");

        foreach (['assertion_links', 'assessments'] as $name) {
            DB::unprepared(<<<SQL
                create trigger {$name}_no_change before update or delete on {$name}
                    for each row execute function revision_rows_append_only();
                create trigger {$name}_no_truncate before truncate on {$name}
                    for each statement execute function revision_rows_append_only();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('assertion_links');
        RevisionTables::drop('assertions', 'assertion_revisions');
    }
};
