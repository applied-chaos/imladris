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
        Schema::create('observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('kind');
            $table->unsignedInteger('class_uid')->nullable();
            $table->string('ocsf_version')->nullable();

            // The content: what the source said. A later Purge may null these three and keep the rest (ADR 0048).
            $table->text('summary')->nullable();
            $table->jsonb('event')->nullable();
            $table->jsonb('source_fields');

            // Time per ADR 0046: an interval, the original text, and the other clocks. Unknown stays null.
            $table->timestampTz('occurred_earliest')->nullable();
            $table->timestampTz('occurred_latest')->nullable();
            $table->text('source_timestamp')->nullable();
            $table->string('source_timezone')->nullable();
            $table->boolean('timezone_assumed')->nullable();
            $table->timestampTz('recorded_at')->nullable();
            $table->timestampTz('discovered_at')->nullable();
            $table->timestampTz('imported_at');

            $table->string('method');
            $table->string('tool');
            $table->string('tool_version')->nullable();
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->foreignUuid('submitted_by')->constrained('principals');
            $table->char('fingerprint', 64)->unique();

            $table->index(['incident_id', 'occurred_earliest']);
            $table->index('class_uid');
        });
        DB::statement("alter table observations add constraint observations_kind_check check (kind in ('ocsf', 'other') and ((kind = 'ocsf') = (class_uid is not null)) and ((kind = 'ocsf') = (ocsf_version is not null)))");
        DB::statement('alter table observations add constraint observations_interval_check check (occurred_earliest is null or occurred_latest is null or occurred_earliest <= occurred_latest)');

        // The child tables key by uuid like every other Incident-owned table, so the audit export can match them to audit rows.
        Schema::create('observation_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('observation_id')->constrained('observations');
            $table->foreignUuid('evidence_item_id')->constrained('evidence_items');
            $table->string('reference');
            $table->unsignedSmallInteger('position');

            $table->unique(['observation_id', 'position']);
            $table->index('evidence_item_id');
        });

        Schema::create('observation_entities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('observation_id')->constrained('observations');
            $table->foreignUuid('entity_id')->constrained('entities');
            $table->string('role')->nullable();

            $table->index('observation_id');
            $table->index('entity_id');
        });

        // Observations are immutable (ADR 0045): a wrong one is retracted in another table (#135), never edited or removed.
        foreach (['observations', 'observation_evidence', 'observation_entities'] as $name) {
            DB::unprepared(<<<SQL
                create or replace function {$name}_immutable() returns trigger language plpgsql as \$\$
                begin
                    raise exception '{$name} are immutable' using errcode = 'restrict_violation';
                end \$\$;
                create trigger {$name}_no_change before update or delete on {$name}
                    for each row execute function {$name}_immutable();
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['observation_entities', 'observation_evidence', 'observations'] as $name) {
            Schema::dropIfExists($name);
            DB::statement("drop function if exists {$name}_immutable()");
        }
    }
};
