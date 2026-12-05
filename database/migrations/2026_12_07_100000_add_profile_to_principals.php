<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('principals', function (Blueprint $table): void {
            $table->string('preferred_name', 100)->nullable();
            $table->string('avatar_choice')->default('provider');
            $table->string('provider_avatar_hash', 64)->nullable();
            $table->string('provider_avatar_url_hash', 64)->nullable();
            $table->foreignUuid('provider_avatar_identity_id')->nullable()->constrained('principal_identities')->nullOnDelete();
            $table->string('upload_avatar_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('principals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('provider_avatar_identity_id');
            $table->dropColumn(['preferred_name', 'avatar_choice', 'provider_avatar_hash', 'provider_avatar_url_hash', 'upload_avatar_hash']);
        });
    }
};
