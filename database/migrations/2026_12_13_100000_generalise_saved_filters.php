<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_filters', function (Blueprint $table): void {
            $table->string('list', 20)->default('timeline');
            $table->text('query')->nullable();
            $table->jsonb('filters')->nullable()->change();
        });
        DB::statement('drop index saved_filters_live_name');
        DB::statement('create unique index saved_filters_live_name on saved_filters (incident_id, list, lower(name)) where deleted_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index saved_filters_live_name');
        DB::table('saved_filters')->where('list', '!=', 'timeline')->delete();
        Schema::table('saved_filters', function (Blueprint $table): void {
            $table->dropColumn(['list', 'query']);
        });
        DB::statement('create unique index saved_filters_live_name on saved_filters (incident_id, lower(name)) where deleted_at is null');
    }
};
