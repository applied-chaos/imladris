<?php

declare(strict_types=1);

use App\Revisions\RevisionTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        RevisionTables::create('actions', 'action_revisions');

        Schema::table('actions', function (Blueprint $table): void {
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->index('incident_id');
        });

        // The targets and supporting Observations of each Action's current Revision, flattened so Entity pages and
        // Purge can find them. The Revision payload stays the source of truth; Action::revisionAppended() rewrites these.
        Schema::create('action_targets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('action_id')->constrained('actions');
            $table->foreignUuid('entity_id')->constrained('entities');

            $table->unique(['action_id', 'entity_id']);
            $table->index('entity_id');
        });

        Schema::create('action_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('action_id')->constrained('actions');
            $table->foreignUuid('observation_id')->constrained('observations');

            $table->unique(['action_id', 'observation_id']);
            $table->index('observation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_observations');
        Schema::dropIfExists('action_targets');
        RevisionTables::drop('actions', 'action_revisions');
    }
};
