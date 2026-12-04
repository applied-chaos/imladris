<?php

declare(strict_types=1);

use function Pest\Laravel\get;

it('builds https URLs from the forwarded headers of a trusted reverse proxy', function (): void {
    get('/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'imladris.example.org', 'X-Forwarded-Port' => '443'])
        ->assertRedirect('https://imladris.example.org/login');
});
