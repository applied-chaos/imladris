<?php

declare(strict_types=1);

use App\Auth\CliClient;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('oauth_clients')->insertOrIgnore([
            'id' => CliClient::ID,
            'name' => CliClient::NAME,
            'secret' => null,
            'provider' => 'principals',
            'redirect_uris' => '[]',
            'grant_types' => json_encode(['urn:ietf:params:oauth:grant-type:device_code', 'refresh_token']),
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('oauth_clients')->where('id', CliClient::ID)->delete();
    }
};
