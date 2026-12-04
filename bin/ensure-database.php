<?php

declare(strict_types=1);

// Creates DB_DATABASE when it is missing, so a fresh worktree or CI run needs no manual setup. Safe to repeat.

$env = static fn (string $key, string $default): string => ($value = getenv($key)) === false || $value === '' ? $default : $value;

$database = $env('DB_DATABASE', 'imladris_test');
if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
    fwrite(STDERR, "DB_DATABASE must match [A-Za-z0-9_]+, got '{$database}'\n");
    exit(1);
}

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=postgres', $env('DB_HOST', '127.0.0.1'), $env('DB_PORT', '5432')),
    $env('DB_USERNAME', 'imladris'),
    $env('DB_PASSWORD', 'imladris'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$exists = $pdo->prepare('select 1 from pg_database where datname = ?');
$exists->execute([$database]);

if ($exists->fetchColumn() === false) {
    $pdo->exec("create database \"{$database}\"");
    echo "created database {$database}\n";
}
