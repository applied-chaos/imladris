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
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->bigIncrements('sequence');
            $table->timestampTz('occurred_at');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->string('entity_type');
            $table->uuid('entity_id');
            $table->string('action');
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();

            $table->index(['entity_type', 'entity_id']);
        });

        DB::unprepared(<<<'SQL'
            create or replace function audit_log_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'audit_log is append-only' using errcode = 'restrict_violation';
            end $$;

            create trigger audit_log_no_change before update or delete on audit_log
                for each row execute function audit_log_append_only();
            create trigger audit_log_no_truncate before truncate on audit_log
                for each statement execute function audit_log_append_only();
            SQL);

        Schema::create('allowlist_entries', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->string('kind');
            $table->string('provider')->nullable();
            $table->string('value');
            $table->boolean('is_admin')->default(false);
        });
        DB::statement("alter table allowlist_entries add constraint allowlist_entries_kind check (kind in ('email', 'username'))");
        DB::statement('alter table allowlist_entries add constraint allowlist_entries_lower check (value = lower(value) and (provider is null or provider = lower(provider)))');
        DB::statement("alter table allowlist_entries add constraint allowlist_entries_email_unqualified check (kind = 'username' or provider is null)");
        DB::statement("create unique index allowlist_entries_live_unique on allowlist_entries (kind, coalesce(provider, ''), value) where deleted_at is null");
    }

    public function down(): void
    {
        Schema::dropIfExists('allowlist_entries');
        Schema::dropIfExists('audit_log');
        DB::statement('drop function if exists audit_log_append_only()');
    }
};
