<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use App\Revisions\RevisionTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        RevisionTables::create('investigations', 'investigation_revisions');

        Schema::table('investigations', function (Blueprint $table): void {
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->index('incident_id');
        });

        // What an Investigation points at. Insert-only; each row names exactly one target, by the column its kind owns.
        // A link to a coverage State Assertion (#138) is a new `kind` that reuses `assertion_id`: widen the check, add no table.
        Schema::create('investigation_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('investigation_id')->constrained('investigations');
            $table->string('kind');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->foreignUuid('assertion_id')->nullable()->constrained('assertions');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->foreignUuid('written_in_run_id')->nullable()->constrained('agent_runs');
            $table->timestampTz('created_at');

            $table->index('assertion_id');
            $table->index('agent_run_id');
        });
        DB::statement(<<<'SQL'
            alter table investigation_links add constraint investigation_links_target_check check (
                (kind = 'agent_run' and agent_run_id is not null and assertion_id is null)
                or (kind = 'assertion' and assertion_id is not null and agent_run_id is null)
            )
            SQL);
        DB::statement('create unique index investigation_links_run_unique on investigation_links (investigation_id, agent_run_id) where agent_run_id is not null');
        DB::statement('create unique index investigation_links_assertion_unique on investigation_links (investigation_id, kind, assertion_id) where assertion_id is not null');
        DB::unprepared(<<<'SQL'
            create trigger investigation_links_no_change before update or delete on investigation_links
                for each row execute function revision_rows_append_only();
            create trigger investigation_links_no_truncate before truncate on investigation_links
                for each statement execute function revision_rows_append_only();
            SQL);

        Schema::create('open_questions', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('investigation_id')->constrained('investigations');
            $table->text('question');
            $table->string('status');
            $table->text('answer')->nullable();
            $table->foreignUuid('raised_by_id')->constrained('principals');
            $table->foreignUuid('raised_in_run_id')->nullable()->constrained('agent_runs');

            $table->index(['investigation_id', 'created_at']);
            $table->index('incident_id');
        });
        DB::statement("alter table open_questions add constraint open_questions_status_check check (status in ('open', 'answered', 'dropped'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('open_questions');
        Schema::dropIfExists('investigation_links');
        RevisionTables::drop('investigations', 'investigation_revisions');
    }
};
