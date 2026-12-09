<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A link is still never deleted or rewritten: the one change allowed is its single null -> set unlink, so history and as-of reads survive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investigation_links', function (Blueprint $table): void {
            $table->timestampTz('unlinked_at')->nullable();
            $table->foreignUuid('unlinked_by_id')->nullable()->constrained('principals');
            $table->foreignUuid('unlinked_in_run_id')->nullable()->constrained('agent_runs');
        });
        DB::statement('alter table investigation_links add constraint investigation_links_unlink_check check ((unlinked_at is null) = (unlinked_by_id is null) and (unlinked_at is not null or unlinked_in_run_id is null))');
        DB::statement('drop index investigation_links_run_unique');
        DB::statement('drop index investigation_links_assertion_unique');
        DB::statement('create unique index investigation_links_run_unique on investigation_links (investigation_id, agent_run_id) where agent_run_id is not null and unlinked_at is null');
        DB::statement('create unique index investigation_links_assertion_unique on investigation_links (investigation_id, kind, assertion_id) where assertion_id is not null and unlinked_at is null');
        DB::unprepared(<<<'SQL'
            create or replace function investigation_links_unlink_only() returns trigger language plpgsql as $$
            begin
                if tg_op = 'UPDATE' and old.unlinked_at is null and new.unlinked_at is not null
                    and (to_jsonb(new) - 'unlinked_at' - 'unlinked_by_id' - 'unlinked_in_run_id') = (to_jsonb(old) - 'unlinked_at' - 'unlinked_by_id' - 'unlinked_in_run_id') then
                    return new;
                end if;
                raise exception 'investigation links only ever change by being unlinked once' using errcode = 'restrict_violation';
            end $$;
            drop trigger investigation_links_no_change on investigation_links;
            create trigger investigation_links_no_delete before delete on investigation_links
                for each row execute function revision_rows_append_only();
            create trigger investigation_links_unlink_only before update on investigation_links
                for each row execute function investigation_links_unlink_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger investigation_links_unlink_only on investigation_links;
            drop trigger investigation_links_no_delete on investigation_links;
            create trigger investigation_links_no_change before update or delete on investigation_links
                for each row execute function revision_rows_append_only();
            drop function investigation_links_unlink_only();
            SQL);
        DB::statement('drop index investigation_links_run_unique');
        DB::statement('drop index investigation_links_assertion_unique');
        DB::statement('alter table investigation_links drop constraint investigation_links_unlink_check');
        Schema::table('investigation_links', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unlinked_in_run_id');
            $table->dropConstrainedForeignId('unlinked_by_id');
            $table->dropColumn('unlinked_at');
        });
        DB::statement('create unique index investigation_links_run_unique on investigation_links (investigation_id, agent_run_id) where agent_run_id is not null');
        DB::statement('create unique index investigation_links_assertion_unique on investigation_links (investigation_id, kind, assertion_id) where assertion_id is not null');
    }
};
