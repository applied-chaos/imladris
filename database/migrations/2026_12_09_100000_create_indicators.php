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
        Schema::create('indicators', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->bigInteger('position')->generatedAs()->always();
            $table->string('code');
            $table->string('name', 200);
            $table->text('description')->default('');
            $table->string('pattern_type');
            $table->text('pattern');
            $table->string('pattern_version', 20)->nullable();
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until')->nullable();
            $table->jsonb('indicator_types')->default('[]');
            $table->jsonb('kill_chain_phases')->default('[]');
            $table->string('review_state');
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->unsignedInteger('link_revision')->default(0);

            $table->unique(['incident_id', 'code']);
        });
        DB::statement('alter table indicators add constraint indicators_valid_window check (valid_until is null or valid_until > valid_from)');
        // md5 keeps the key under the btree row limit; the pattern is stored canonical for STIX, as given for the opaque types
        DB::statement('create unique index indicators_live_pattern on indicators (incident_id, pattern_type, md5(pattern)) where deleted_at is null');

        Schema::create('indicator_links', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('indicator_id')->constrained('indicators');
            $table->string('relation');
            $table->foreignUuid('observation_id')->nullable()->constrained('observations');
            $table->foreignUuid('reference_id')->nullable()->constrained('reference_items');

            $table->index('observation_id');
        });
        DB::statement('alter table indicator_links add constraint indicator_links_one_target check ((observation_id is null) <> (reference_id is null))');
        DB::statement('create unique index indicator_links_live_observation on indicator_links (indicator_id, relation, observation_id) where deleted_at is null and observation_id is not null');
        DB::statement('create unique index indicator_links_live_reference on indicator_links (indicator_id, relation, reference_id) where deleted_at is null and reference_id is not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_links');
        Schema::dropIfExists('indicators');
    }
};
