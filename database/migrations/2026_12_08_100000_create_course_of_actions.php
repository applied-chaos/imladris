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
        Schema::create('course_of_actions', function (Blueprint $table): void {
            RecordColumns::add($table);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->bigInteger('position')->generatedAs()->always();
            $table->string('code');
            $table->string('name', 200);
            $table->text('description')->default('');
            $table->string('status');
            $table->foreignUuid('owner_id')->nullable()->constrained('principals');
            $table->date('due')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->string('review_state');
            $table->unsignedSmallInteger('confidence')->nullable();
            $table->unsignedInteger('link_revision')->default(0);

            $table->unique(['incident_id', 'code']);
            $table->index(['incident_id', 'status']);
        });

        Schema::create('course_of_action_targets', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('course_of_action_id')->constrained('course_of_actions');
            $table->string('relation');
            $table->foreignUuid('observation_id')->nullable()->constrained('observations');
            $table->foreignUuid('reference_id')->nullable()->constrained('reference_items');

            $table->index('observation_id');
        });
        DB::statement('alter table course_of_action_targets add constraint course_of_action_targets_one_target check ((observation_id is null) <> (reference_id is null))');
        DB::statement('create unique index course_of_action_targets_live_observation on course_of_action_targets (course_of_action_id, relation, observation_id) where deleted_at is null and observation_id is not null');
        DB::statement('create unique index course_of_action_targets_live_reference on course_of_action_targets (course_of_action_id, relation, reference_id) where deleted_at is null and reference_id is not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('course_of_action_targets');
        Schema::dropIfExists('course_of_actions');
    }
};
