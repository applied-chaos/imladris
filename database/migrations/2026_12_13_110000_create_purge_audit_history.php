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
        // Which Incident an audit row's record belonged to, kept after an Incident Purge deletes the record, so the Incident's audit export
        // still finds its content-free entries (ADR 0053). `incident_reference` is text, not `incident_id`: like tombstones, these outlive the Incident's data.
        Schema::create('purge_audit_history', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUuid('purge_id')->constrained('purges');
            $table->string('incident_reference');
            $table->string('entity_type');
            $table->uuid('entity_id');

            $table->unique(['entity_type', 'entity_id']);
            $table->index('incident_reference');
        });

        DB::unprepared(<<<'SQL'
            create or replace function purge_audit_history_insert_only() returns trigger language plpgsql as $$
            begin
                raise exception 'purge_audit_history is insert-only' using errcode = 'restrict_violation';
            end $$;
            create trigger purge_audit_history_no_change before update or delete on purge_audit_history
                for each row execute function purge_audit_history_insert_only();
            create trigger purge_audit_history_no_truncate before truncate on purge_audit_history
                for each statement execute function purge_audit_history_insert_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('purge_audit_history');
        DB::statement('drop function if exists purge_audit_history_insert_only()');
    }
};
