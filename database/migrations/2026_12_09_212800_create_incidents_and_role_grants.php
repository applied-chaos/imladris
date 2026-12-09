<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use App\References\ReferenceColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table): void {
            RecordColumns::add($table);
            ReferenceColumn::add($table);
            $table->uuid('parent_id')->nullable()->index();
            $table->string('title');
            $table->text('summary')->nullable();
        });
        // After the create: the key it references does not exist yet while the table is being built.
        Schema::table('incidents', function (Blueprint $table): void {
            $table->foreign('parent_id')->references('id')->on('incidents');
        });

        // `role` has no CHECK: the Role enum is the one list, so a new Role needs no migration.
        Schema::create('role_grants', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->string('role');

            $table->index('principal_id');
        });
        DB::statement('create unique index role_grants_live_unique on role_grants (incident_id, principal_id, role) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('role_grants');
        Schema::dropIfExists('incidents');
    }
};
