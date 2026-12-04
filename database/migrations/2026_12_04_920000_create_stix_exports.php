<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stix_exports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('status');
            $table->jsonb('options');
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('object_count')->nullable();
            $table->unsignedInteger('omitted_above_ceiling')->nullable();
            $table->unsignedInteger('citations_withheld')->nullable();
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->index(['incident_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stix_exports');
    }
};
