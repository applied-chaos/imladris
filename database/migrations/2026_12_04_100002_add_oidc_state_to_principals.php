<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('principals', function (Blueprint $table): void {
            $table->text('oidc_refresh_token')->nullable();
            $table->timestampTz('groups_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('principals', function (Blueprint $table): void {
            $table->dropColumn(['oidc_refresh_token', 'groups_checked_at']);
        });
    }
};
