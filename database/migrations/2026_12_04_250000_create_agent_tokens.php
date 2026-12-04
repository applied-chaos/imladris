<?php

declare(strict_types=1);

use App\Agents\AgentClient;
use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('oauth_clients')->insertOrIgnore([
            'id' => AgentClient::ID,
            'name' => AgentClient::NAME,
            'secret' => null,
            'provider' => 'principals',
            'redirect_uris' => '[]',
            'grant_types' => json_encode(['personal_access']),
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('agent_tokens', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->foreignUuid('issued_by')->constrained('principals');
            $table->char('passport_token_id', 80)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->string('last_used_ip')->nullable();
            $table->unsignedBigInteger('use_count')->default(0);

            $table->index(['incident_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_tokens');
        DB::table('oauth_clients')->where('id', AgentClient::ID)->delete();
    }
};
