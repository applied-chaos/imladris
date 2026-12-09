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
        Schema::table('principals', function (Blueprint $table): void {
            $table->string('kind')->default('person');
        });

        Schema::create('agent_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->constrained('principals');
            $table->foreignUuid('incident_id')->nullable()->constrained('incidents');
            $table->string('model');
            $table->jsonb('tools');
            $table->text('purpose');
            $table->timestampTz('opened_at');
            $table->timestampTz('last_activity_at');
            $table->timestampTz('closed_at')->nullable();
            $table->string('close_reason')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index(['agent_id', 'closed_at']);
        });
        DB::statement('create index agent_runs_open_activity on agent_runs (last_activity_at) where closed_at is null');
        DB::statement('alter table agent_runs add constraint agent_runs_close_check check ((closed_at is null) = (close_reason is null))');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
        Schema::table('principals', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
