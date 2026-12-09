<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('principal_id')->constrained('principals')->cascadeOnDelete();
            $table->string('key', 255);
            $table->char('request_hash', 64);
            // Null while the first request is still running.
            $table->unsignedSmallInteger('status')->nullable();
            $table->text('response_body')->nullable();
            $table->string('response_content_type')->nullable();
            $table->timestampsTz();

            $table->unique(['principal_id', 'key']);
            $table->index('created_at');
        });
    }
};
