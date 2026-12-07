<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/functions.php';

// Laravel gives each parallel worker its own database; Valkey keys need their own prefix too.
$token = getenv('TEST_TOKEN');
if (is_string($token) && $token !== '') {
    $base = getenv('REDIS_PREFIX');
    $prefix = (is_string($base) && $base !== '' ? $base : 'imladris-test:')."{$token}:";
    putenv("REDIS_PREFIX={$prefix}");
    $_ENV['REDIS_PREFIX'] = $_SERVER['REDIS_PREFIX'] = $prefix;

    // Empty DB per worker: concurrent migrate:fresh wipes overflow PostgreSQL's lock table; Pest ignores --recreate-databases.
    $env = static fn (string $key, string $default): string => is_string($value = getenv($key)) && $value !== '' ? $value : $default;
    $database = $env('DB_DATABASE', 'imladris_test')."_test_{$token}";
    if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
        throw new RuntimeException("Bad worker database name '{$database}'.");
    }
    $pdo = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=postgres', $env('DB_HOST', '127.0.0.1'), $env('DB_PORT', '5432')),
        $env('DB_USERNAME', 'imladris'),
        $env('DB_PASSWORD', 'imladris'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $pdo->exec("drop database if exists \"{$database}\" with (force)");
    $pdo->exec("create database \"{$database}\"");
    unset($pdo);
}

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
