<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;

it('renders the Home page through Inertia with the health report', function () {
    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Home')
            ->where('health.status', 'ok')
            ->where('health.checks.database', 'ok'));
});
