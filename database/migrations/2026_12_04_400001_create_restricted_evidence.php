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
        Schema::table('evidence', function (Blueprint $table): void {
            $table->uuid('redacted_from_id')->nullable();
            $table->foreign('redacted_from_id')->references('id')->on('evidence');
            $table->index('redacted_from_id');
        });
        DB::statement('alter table evidence add constraint evidence_redacted_not_self check (redacted_from_id is distinct from id)');

        Schema::create('evidence_named_members', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('evidence_id')->constrained('evidence');
            $table->foreignUuid('principal_id')->constrained('principals');

            $table->index('incident_id');
        });
        // A removed member's row is a tombstone, so naming them again makes a new row and restores nothing.
        DB::statement('create unique index evidence_named_members_active on evidence_named_members (evidence_id, principal_id) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_named_members');
        DB::statement('alter table evidence drop constraint evidence_redacted_not_self');
        Schema::table('evidence', function (Blueprint $table): void {
            $table->dropForeign(['redacted_from_id']);
            $table->dropColumn('redacted_from_id');
        });
    }
};
