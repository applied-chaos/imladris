<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clock_skew_corrections', function (Blueprint $table): void {
            $table->foreignUuid('agent_run_id')->nullable()->constrained('agent_runs');
        });
    }

    public function down(): void
    {
        Schema::table('clock_skew_corrections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('agent_run_id');
        });
    }
};
