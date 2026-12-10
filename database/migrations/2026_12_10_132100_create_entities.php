<?php

declare(strict_types=1);

use App\Revisions\RevisionTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        RevisionTables::create('entities', 'entity_revisions');

        // The identifiers of each Entity's current Revision, flattened so they can be indexed and constrained. The Revision
        // payload stays the source of truth; Entities::project() rewrites these rows whenever the head moves.
        Schema::create('entity_identifiers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUuid('entity_id')->constrained('entities');
            $table->string('namespace');
            $table->string('value');
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_to')->nullable();
            $table->string('source');

            $table->index(['namespace', 'value']);
            $table->index('entity_id');
        });
        DB::statement('alter table entity_identifiers add constraint entity_identifiers_window_check check (valid_from is null or valid_to is null or valid_from < valid_to)');
        // Windows are half-open [from, to), so one Entity's identifier can end at the instant another's begins.
        DB::statement("alter table entity_identifiers add constraint entity_identifiers_no_overlap exclude using gist (namespace with =, value with =, tstzrange(valid_from, valid_to, '[)') with &&)");
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_identifiers');
        RevisionTables::drop('entities', 'entity_revisions');
    }
};
