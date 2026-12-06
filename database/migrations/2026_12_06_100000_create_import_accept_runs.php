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
        Schema::create('import_accept_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('import_id')->constrained('imports');
            $table->foreignUuid('requested_by')->constrained('principals');
            $table->string('status');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->jsonb('accepted')->default('[]');
            $table->jsonb('skipped')->default('[]');
            $table->jsonb('problems')->default('[]');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->index(['import_id', 'created_at']);
        });
        // One accept in flight per Import: a second request finds the first instead of racing it.
        DB::statement("create unique index import_accept_runs_in_flight on import_accept_runs (import_id) where status in ('queued', 'running')");
    }

    public function down(): void
    {
        Schema::dropIfExists('import_accept_runs');
    }
};
