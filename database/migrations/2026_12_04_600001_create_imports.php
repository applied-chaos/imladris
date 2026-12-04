<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code');
            $table->string('status');
            $table->string('bundle_sha256', 64);
            $table->string('bundle_version')->nullable();
            $table->string('source')->nullable();
            $table->string('content_type')->nullable();
            $table->string('path')->nullable();
            $table->jsonb('problems')->default('[]');
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('rolled_back_at')->nullable();
            $table->foreignUuid('rolled_back_by')->nullable()->constrained('principals');

            $table->unique(['incident_id', 'code']);
        });
        // One live copy of a bundle per Incident: sending the same bytes again finds the earlier Import.
        DB::statement("create unique index imports_live_bundle on imports (incident_id, bundle_sha256) where deleted_at is null and rolled_back_at is null and status <> 'failed'");

        // A ledger written once per bundle record, in the Import's own transaction; `added` is the only column that changes.
        Schema::create('import_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('import_id')->constrained('imports');
            $table->string('record_type');
            $table->uuid('record_id');
            $table->string('code');
            $table->string('local_id');
            $table->string('outcome');
            $table->jsonb('warnings')->default('[]');
            $table->jsonb('added')->default('[]');
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['import_id', 'local_id']);
            $table->index(['incident_id', 'record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_records');
        Schema::dropIfExists('imports');
    }
};
