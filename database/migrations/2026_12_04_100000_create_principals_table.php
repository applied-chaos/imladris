<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind');
            $table->string('issuer')->nullable();
            $table->string('subject')->nullable();
            $table->string('username')->unique();
            $table->string('display_name');
            $table->boolean('is_admin')->default(false);
            $table->timestamp('created_at');
            $table->timestamp('updated_at');

            $table->unique(['issuer', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principals');
    }
};
