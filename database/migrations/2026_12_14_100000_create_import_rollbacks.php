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
        Schema::create('import_rollbacks', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            // A code, not a foreign key: imports.rollback_id already points here, and a cycle would defeat Purge's ordering.
            $table->string('root_code');
            $table->jsonb('import_codes');
            $table->timestamp('rolled_back_at');
        });

        Schema::table('imports', function (Blueprint $table): void {
            $table->foreignUuid('rollback_id')->nullable()->constrained('import_rollbacks');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('rollback_id');
        });
        Schema::dropIfExists('import_rollbacks');
    }
};
