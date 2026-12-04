<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bundle_exports', function (Blueprint $table): void {
            $table->unsignedInteger('withheld_evidence')->nullable();
            $table->unsignedInteger('withheld_citations')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bundle_exports', function (Blueprint $table): void {
            $table->dropColumn(['withheld_evidence', 'withheld_citations']);
        });
    }
};
