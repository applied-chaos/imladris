<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

use function Pest\Laravel\getJson;

it('reports PostgreSQL, Valkey and the queue as reachable', function () {
    getJson('/healthz')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'checks' => ['database' => 'ok', 'valkey' => 'ok', 'queue' => 'ok'],
        ]);
});

it('answers 503 and names the failing check when PostgreSQL is unreachable', function () {
    $port = config('database.connections.pgsql.port');
    config(['database.connections.pgsql.port' => 1]);
    DB::purge('pgsql');

    try {
        getJson('/healthz')
            ->assertStatus(503)
            ->assertJsonPath('status', 'failing')
            ->assertJsonPath('checks.database', 'failing')
            ->assertJsonPath('checks.valkey', 'ok');
    } finally {
        config(['database.connections.pgsql.port' => $port]);
        DB::purge('pgsql');
    }
});

it('answers 503 when Valkey is unreachable', function () {
    config(['database.redis.default.port' => 1]);
    Redis::purge();

    getJson('/healthz')
        ->assertStatus(503)
        ->assertJsonPath('checks.valkey', 'failing')
        ->assertJsonPath('checks.queue', 'failing')
        ->assertJsonPath('checks.database', 'ok');
});

it('still answers 503 JSON when Valkey is down and sessions live in Valkey', function () {
    config(['session.driver' => 'redis', 'database.redis.default.port' => 1, 'database.redis.default.max_retries' => 0]);
    Redis::purge();

    getJson('/healthz')
        ->assertStatus(503)
        ->assertJsonPath('checks.valkey', 'failing');
});
