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
        Schema::create('incident_reports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('code', 16);
            $table->string('status');
            $table->jsonb('content');
            $table->foreignUuid('approved_by_id')->nullable()->constrained('principals');
            $table->timestampTz('approved_at')->nullable();
        });
        DB::statement('create unique index incident_reports_code on incident_reports (incident_id, code)');

        Schema::create('report_exports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('report_id')->constrained('incident_reports');
            $table->string('format');
            $table->string('status');
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->index(['report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('incident_reports');
    }
};
