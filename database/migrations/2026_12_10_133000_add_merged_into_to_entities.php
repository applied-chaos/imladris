<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Derived from the current Revision's payload (`Entity::revisionAppended`), so redirects can be followed without decoding it.
        Schema::table('entities', function (Blueprint $table): void {
            $table->foreignUuid('merged_into')->nullable()->constrained('entities');
            $table->index('merged_into');
        });
    }

    public function down(): void
    {
        Schema::table('entities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('merged_into');
        });
    }
};
