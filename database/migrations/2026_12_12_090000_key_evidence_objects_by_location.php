<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Identical bytes registered as an original and as Derived Evidence are stored under both prefixes (ADR 0042), so the stored key, not the digest, is what is unique.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table evidence_objects drop constraint evidence_objects_sha256_unique');
        DB::statement('alter table evidence_objects add constraint evidence_objects_key_unique unique (key)');
        DB::statement('create index evidence_objects_sha256_index on evidence_objects (sha256)');
    }

    public function down(): void
    {
        DB::statement('drop index evidence_objects_sha256_index');
        DB::statement('alter table evidence_objects drop constraint evidence_objects_key_unique');
        DB::statement('alter table evidence_objects add constraint evidence_objects_sha256_unique unique (sha256)');
    }
};
