<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRACKS = ['attacker', 'exfiltration', 'defender', 'remediation', 'investigation'];

    public function up(): void
    {
        foreach (['observations' => 'track', 'evidence_items' => 'default_track', 'principals' => 'default_track'] as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->string($column)->nullable();
            });
            $values = "'".implode("', '", self::TRACKS)."'";
            DB::statement("alter table {$table} add constraint {$table}_{$column}_known check ({$column} is null or {$column} in ({$values}))");
        }
    }

    public function down(): void
    {
        foreach (['observations' => 'track', 'evidence_items' => 'default_track', 'principals' => 'default_track'] as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->dropColumn($column);
            });
        }
    }
};
