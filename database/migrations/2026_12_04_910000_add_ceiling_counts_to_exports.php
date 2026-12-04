<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timeline_exports', function (Blueprint $table): void {
            $table->unsignedInteger('omitted_above_ceiling')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('timeline_exports', function (Blueprint $table): void {
            $table->dropColumn('omitted_above_ceiling');
        });
    }
};
