<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Queued jobs (evidence verification) change audited rows with no Principal acting; null author_id means the system.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table audit_log alter column author_id drop not null');
    }

    public function down(): void
    {
        DB::statement('alter table audit_log alter column author_id set not null');
    }
};
