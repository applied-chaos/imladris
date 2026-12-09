<?php

declare(strict_types=1);

namespace App\Revisions;

use App\References\ReferenceColumn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Migration helper: a head table plus its immutable Revision table, wired the way `Revisions` expects (ADR 0041). */
final class RevisionTables
{
    public static function create(string $head, string $revisions): void
    {
        Schema::create($head, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->uuid('current_revision_id')->nullable();
            $table->timestampTz('created_at');
        });

        Schema::create($revisions, function (Blueprint $table) use ($head): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('record_id')->constrained($head);
            $table->unsignedInteger('number');
            $table->jsonb('payload');
            $table->timestampTz('recorded_at');
            $table->foreignUuid('author_id')->constrained('principals');
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
            $table->text('reason')->nullable();

            $table->unique(['record_id', 'number']);
            $table->unique(['record_id', 'id']);
            $table->index(['record_id', 'recorded_at']);
        });

        // A head can only point at one of its own Revisions; null (a head with no Revision yet) skips the check.
        Schema::table($head, function (Blueprint $table) use ($revisions): void {
            $table->foreign(['id', 'current_revision_id'])->references(['record_id', 'id'])->on($revisions);
        });

        // Names come from migrations, never from input; this keeps it that way.
        assert(preg_match('/^[a-z][a-z0-9_]*$/', $revisions) === 1);

        /** @var literal-string $triggers */
        $triggers = <<<SQL
            create trigger {$revisions}_no_change before update or delete on {$revisions}
                for each row execute function revision_rows_append_only();
            create trigger {$revisions}_no_truncate before truncate on {$revisions}
                for each statement execute function revision_rows_append_only();
            SQL;
        DB::unprepared($triggers);
    }

    public static function drop(string $head, string $revisions): void
    {
        Schema::table($head, function (Blueprint $table): void {
            $table->dropForeign(['id', 'current_revision_id']);
        });
        Schema::dropIfExists($revisions);
        Schema::dropIfExists($head);
    }
}
