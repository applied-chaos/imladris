<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evidence', function (Blueprint $table): void {
            $table->string('custody_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evidence', function (Blueprint $table): void {
            $table->dropColumn('custody_note');
        });
    }
};
