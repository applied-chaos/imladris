<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observations', function (Blueprint $table): void {
            $table->index(['incident_id', 'kind', 'natural_key']);
            $table->dropIndex(['incident_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('observations', function (Blueprint $table): void {
            $table->index(['incident_id', 'kind']);
            $table->dropIndex(['incident_id', 'kind', 'natural_key']);
        });
    }
};
