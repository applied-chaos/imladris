<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use App\Settings\SystemSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false, authored: false);
            $table->string('default_tlp');
            $table->string('default_pap');
        });
        DB::table('system_settings')->insert([
            'id' => SystemSettings::ID,
            'default_tlp' => 'AMBER',
            'default_pap' => 'AMBER',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('incidents', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('code')->unique();
            $table->string('title');
            $table->text('summary')->default('');
            $table->string('status')->default('open');
            $table->string('default_tlp');
            $table->string('default_pap');
        });

        Schema::create('incident_members', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->foreignUuid('added_by')->constrained('principals');
            $table->string('role');
        });
        DB::statement('create unique index incident_members_active_unique on incident_members (incident_id, principal_id) where deleted_at is null');

        $this->createAuditLog();
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        DB::statement('drop function if exists audit_log_append_only()');
        DB::statement('drop function if exists audit_log_assign_sequence()');
        Schema::dropIfExists('incident_members');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('system_settings');
    }

    private function createAuditLog(): void
    {
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->bigInteger('sequence')->primary();
            $table->timestampTz('occurred_at');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->uuid('incident_id')->nullable();
            $table->string('entity_type');
            $table->uuid('entity_id');
            $table->string('action');
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();

            $table->index(['incident_id', 'sequence']);
        });
        DB::statement('create sequence audit_log_sequence_seq owned by audit_log.sequence');

        // The advisory lock makes sequence order equal commit order, so a client resuming "after N" misses nothing (ADR 0016).
        DB::unprepared(<<<'SQL'
            create or replace function audit_log_assign_sequence() returns trigger language plpgsql as $$
            begin
                perform pg_advisory_xact_lock(7311001);
                new.sequence := nextval('audit_log_sequence_seq');
                return new;
            end $$;

            create or replace function audit_log_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end $$;

            create trigger audit_log_sequence before insert on audit_log
                for each row execute function audit_log_assign_sequence();
            create trigger audit_log_no_change before update or delete on audit_log
                for each row execute function audit_log_append_only();
            create trigger audit_log_no_truncate before truncate on audit_log
                for each statement execute function audit_log_append_only();
            SQL);
    }
};
