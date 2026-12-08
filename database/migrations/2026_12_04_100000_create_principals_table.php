<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('username')->unique();
            $table->string('display_name');
            $table->string('preferred_name', 100)->nullable();
            $table->boolean('is_admin')->default(false);
            $table->timestampTz('groups_checked_at')->nullable();
            $table->string('avatar_choice')->default('provider');
            $table->string('provider_avatar_hash', 64)->nullable();
            $table->string('provider_avatar_url_hash', 64)->nullable();
            $table->string('upload_avatar_hash', 64)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('updated_at');
        });

        Schema::create('principal_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->string('provider');
            $table->string('subject');
            $table->string('username');
            $table->string('email')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->boolean('admin_claim')->default(false);
            $table->text('refresh_token')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['provider', 'subject']);
            $table->index('principal_id');
        });
        DB::statement('create index principal_identities_verified_email on principal_identities (lower(email)) where email_verified');

        Schema::table('principals', function (Blueprint $table): void {
            $table->foreignUuid('provider_avatar_identity_id')->nullable()->constrained('principal_identities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('principals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('provider_avatar_identity_id');
        });
        Schema::dropIfExists('principal_identities');
        Schema::dropIfExists('principals');
    }
};
