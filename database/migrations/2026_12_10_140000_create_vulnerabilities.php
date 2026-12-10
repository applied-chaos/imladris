<?php

declare(strict_types=1);

use App\References\ReferenceColumn;
use App\Revisions\RevisionTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        RevisionTables::create('vulnerabilities', 'vulnerability_revisions');

        // The identity of a Vulnerability never changes, so it lives on the head, where it can be unique; the Revision holds the rest.
        Schema::table('vulnerabilities', function (Blueprint $table): void {
            $table->string('kind');
            $table->string('identifier');
        });
        DB::statement("alter table vulnerabilities add constraint vulnerabilities_kind_check check (kind in ('cve', 'cwe', 'local'))");
        DB::statement('create unique index vulnerabilities_identifier_unique on vulnerabilities (lower(identifier))');

        // A Vulnerability on one Entity, shared by every Incident that links it. Insert-only: what changes is the state, and that is Assertions.
        Schema::create('vulnerability_instances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->foreignUuid('vulnerability_id')->constrained('vulnerabilities');
            $table->foreignUuid('entity_id')->constrained('entities');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->timestampTz('created_at');

            $table->unique(['vulnerability_id', 'entity_id']);
            $table->index('entity_id');
        });

        Schema::create('vulnerability_instance_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('instance_id')->constrained('vulnerability_instances');
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->timestampTz('created_at');

            $table->unique(['instance_id', 'incident_id']);
            $table->index('incident_id');
        });

        DB::unprepared(<<<'SQL'
            create trigger vulnerability_instances_no_change before update or delete on vulnerability_instances
                for each row execute function revision_rows_append_only();
            create trigger vulnerability_instances_no_truncate before truncate on vulnerability_instances
                for each statement execute function revision_rows_append_only();
            create trigger vulnerability_instance_incidents_no_change before update or delete on vulnerability_instance_incidents
                for each row execute function revision_rows_append_only();
            create trigger vulnerability_instance_incidents_no_truncate before truncate on vulnerability_instance_incidents
                for each statement execute function revision_rows_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('vulnerability_instance_incidents');
        Schema::dropIfExists('vulnerability_instances');
        RevisionTables::drop('vulnerabilities', 'vulnerability_revisions');
    }
};
