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
        Schema::create('evidence', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->string('title');
            $table->string('type');
            $table->text('description')->default('');
            $table->string('filename')->nullable();
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('status');
            $table->string('storage_key');
            $table->text('multipart_upload_id')->nullable();
            $table->string('source_system');
            $table->string('collection_method');
            $table->timestampTz('collected_at');
            $table->foreignUuid('collected_by')->constrained('principals');
            $table->uuid('supersedes_id')->nullable();

            $table->unique(['incident_id', 'code']);
        });

        Schema::table('evidence', function (Blueprint $table): void {
            $table->foreign('supersedes_id')->references('id')->on('evidence');
        });

        Schema::create('custody_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('evidence_id')->constrained('evidence');
            $table->timestampTz('occurred_at');
            $table->foreignUuid('by_id')->nullable()->constrained('principals');
            $table->string('action');
            $table->text('detail')->default('');
            $table->boolean('hash_verified')->default(false);

            $table->index(['evidence_id', 'id']);
        });

        // ADR 0002: stored Evidence is immutable. Only a pending upload may change, when verification settles it.
        DB::unprepared(<<<'SQL'
            create or replace function evidence_immutable() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' or old.status <> 'pending' then
                    raise exception 'evidence is immutable' using errcode = 'restrict_violation';
                end if;
                return new;
            end $$;

            create or replace function custody_entries_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'custody_entries is append-only' using errcode = 'restrict_violation';
            end $$;

            create trigger evidence_immutable before update or delete on evidence
                for each row execute function evidence_immutable();
            create trigger custody_entries_no_change before update or delete on custody_entries
                for each row execute function custody_entries_append_only();
            create trigger custody_entries_no_truncate before truncate on custody_entries
                for each statement execute function custody_entries_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('custody_entries');
        Schema::dropIfExists('evidence');
        DB::statement('drop function if exists custody_entries_append_only()');
        DB::statement('drop function if exists evidence_immutable()');
    }
};
