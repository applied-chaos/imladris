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
        Schema::create('nvd_mirror', function (Blueprint $table): void {
            $table->string('cve_id')->primary();
            $table->timestampTz('last_modified');
            $table->string('vuln_status');
            $table->timestampTz('published')->nullable();
            $table->jsonb('data');
        });

        Schema::create('nvd_feeds', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('sha256', 64);
            $table->timestampTz('last_modified')->nullable();
            $table->unsignedInteger('cve_count');
            $table->timestampTz('fetched_at');
        });

        Schema::create('nvd_mirror_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status');
            $table->foreignUuid('requested_by')->nullable()->constrained('principals');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('progress')->default('{}');
            $table->text('message')->nullable();
            $table->unsignedInteger('items_created')->default(0);
            $table->unsignedInteger('items_updated')->default(0);
            $table->timestampsTz();
        });

        Schema::create('nvd_item_totals', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->unsignedBigInteger('created')->default(0);
            $table->unsignedBigInteger('updated')->default(0);
        });
        DB::table('nvd_item_totals')->insert(['id' => 1]);
    }
};
