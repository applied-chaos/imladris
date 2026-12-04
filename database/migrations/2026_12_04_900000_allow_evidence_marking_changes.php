<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 0019 lets any record's marking change, Evidence included. Stored Evidence stays frozen in every other column
 * (ADR 0002). The function is patched in place, so a ticket that edits it too (the Purge exception) keeps its change.
 */
return new class extends Migration
{
    private const GUARD = "if tg_op = 'DELETE' or old.status <> 'pending' then";

    private const COLUMNS = "'tlp' - 'pap' - 'version' - 'author_id' - 'updated_at'";

    public function up(): void
    {
        $this->patch(
            self::GUARD,
            "if tg_op = 'UPDATE' and (to_jsonb(new) - ".self::COLUMNS.') = (to_jsonb(old) - '.self::COLUMNS.") then\n                    return new;\n                end if;\n                ".self::GUARD,
        );
    }

    public function down(): void
    {
        $this->patch(
            "if tg_op = 'UPDATE' and (to_jsonb(new) - ".self::COLUMNS.') = (to_jsonb(old) - '.self::COLUMNS.") then\n                    return new;\n                end if;\n                ".self::GUARD,
            self::GUARD,
        );
    }

    private function patch(string $from, string $to): void
    {
        $definition = DB::scalar("select pg_get_functiondef('evidence_immutable'::regproc)");
        assert(is_string($definition) && str_contains($definition, $from), 'evidence_immutable() no longer has the expected guard');
        DB::unprepared(str_replace($from, $to, $definition));
    }
};
