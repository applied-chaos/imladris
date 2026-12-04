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
        Schema::create('reference_items', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('kind');
            $table->string('code')->unique();
            $table->string('natural_key');
            $table->string('external_id')->nullable();
            $table->string('stix_id')->nullable();
            $table->string('name');
            $table->text('description')->default('');
            $table->jsonb('details')->default('{}');
            $table->index('external_id');
        });
        DB::statement('create unique index reference_items_natural_key_unique on reference_items (kind, natural_key) where deleted_at is null');
        DB::statement('create unique index reference_items_stix_id_unique on reference_items (stix_id) where stix_id is not null and deleted_at is null');

        Schema::create('reference_relations', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('type');
            $table->foreignUuid('source_id')->constrained('reference_items');
            $table->foreignUuid('target_id')->constrained('reference_items');
            $table->string('stix_id')->nullable();
            $table->index('target_id');
        });
        DB::statement('create unique index reference_relations_unique on reference_relations (type, source_id, target_id) where deleted_at is null');
        DB::statement('create unique index reference_relations_stix_id_unique on reference_relations (stix_id) where stix_id is not null and deleted_at is null');

        Schema::create('reference_proposals', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('action');
            $table->foreignUuid('reference_id')->nullable()->constrained('reference_items');
            $table->jsonb('payload');
            $table->string('state');
            $table->foreignUuid('proposed_by')->constrained('principals');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('principals');
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('reason')->default('');
            $table->foreignUuid('result_id')->nullable()->constrained('reference_items');
            $table->index(['state', 'created_at']);
        });

        Schema::create('reference_imports', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('source');
            $table->string('path')->nullable();
            $table->string('status');
            $table->jsonb('counts')->nullable();
            $table->unsignedInteger('skipped')->default(0);
            $table->text('error')->nullable();
            $table->timestampTz('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_imports');
        Schema::dropIfExists('reference_proposals');
        Schema::dropIfExists('reference_relations');
        Schema::dropIfExists('reference_items');
    }
};
