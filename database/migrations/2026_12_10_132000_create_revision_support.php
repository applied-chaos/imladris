<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create extension if not exists btree_gist;

            create or replace function revision_rows_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'revision rows are append-only' using errcode = 'restrict_violation';
            end $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop function if exists revision_rows_append_only()');
    }
};
