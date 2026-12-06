<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use App\Tags\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A null incident_id is a system-wide Tag, which is why Purge never takes one.
        Schema::create('tags', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false, authored: false);
            $table->foreignUuid('incident_id')->nullable()->constrained('incidents');
            $table->string('name', 50);
            $table->string('color', 20)->nullable();
            $table->boolean('exportable')->default(false);
        });
        DB::statement("alter table tags add constraint tags_name_format check (name ~ '^[a-z0-9:-]{1,50}$')");
        DB::statement('create unique index tags_live_system_name on tags (name) where deleted_at is null and incident_id is null');
        DB::statement('create unique index tags_live_local_name on tags (incident_id, name) where deleted_at is null and incident_id is not null');

        Schema::create('tag_uses', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('tag_id')->constrained('tags');
            $table->string('taggable_type', 30);
            $table->uuid('taggable_id');

            $table->index(['taggable_type', 'taggable_id']);
        });
        DB::statement('create unique index tag_uses_live on tag_uses (tag_id, taggable_type, taggable_id) where deleted_at is null');

        DB::table('tags')->insert([
            'id' => Tag::KEY_ID,
            'version' => 1,
            'incident_id' => null,
            'name' => 'key',
            'color' => 'amber',
            'exportable' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_uses');
        Schema::dropIfExists('tags');
    }
};
