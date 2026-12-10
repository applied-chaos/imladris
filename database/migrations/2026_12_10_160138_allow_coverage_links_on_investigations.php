<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table investigation_links drop constraint investigation_links_target_check');
        DB::statement(<<<'SQL'
            alter table investigation_links add constraint investigation_links_target_check check (
                (kind = 'agent_run' and agent_run_id is not null and assertion_id is null)
                or (kind in ('assertion', 'coverage_state_assertion') and assertion_id is not null and agent_run_id is null)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('alter table investigation_links drop constraint investigation_links_target_check');
        DB::statement(<<<'SQL'
            alter table investigation_links add constraint investigation_links_target_check check (
                (kind = 'agent_run' and agent_run_id is not null and assertion_id is null)
                or (kind = 'assertion' and assertion_id is not null and agent_run_id is null)
            )
            SQL);
    }
};
