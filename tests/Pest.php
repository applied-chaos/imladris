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
}

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
