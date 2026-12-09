<?php

declare(strict_types=1);

use App\References\ReferenceColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['agent_runs', 'role_grants', 'purges', 'clock_skew_corrections', 'open_questions', 'allowlist_entries'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, ReferenceColumn::add(...));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('reference_number');
            });
        }
    }
};
