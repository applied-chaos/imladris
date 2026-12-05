<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observation_references', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('observation_id')->constrained('observations');
            $table->string('field');
            $table->unsignedInteger('position');
            $table->foreignUuid('referenced_id')->constrained('observations');

            $table->unique(['observation_id', 'field', 'position']);
            $table->index('referenced_id');
        });

        Schema::table('observations', function (Blueprint $table): void {
            $table->unsignedInteger('reference_revision')->default(0);
        });
    }
};
