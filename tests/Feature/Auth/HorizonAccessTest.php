<?php

declare(strict_types=1);

use Tests\Support\BrowserSession;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\get;

it('opens Horizon to admins only', function (bool $admin, int $status): void {
    FakeIdentityProvider::install(groups: $admin ? ['imladris-admins'] : []);
    $browser = BrowserSession::login();

    $browser->get('/horizon', json: false)->assertStatus($status);
})->with([
    'admin' => [true, 200],
    'member' => [false, 403],
]);

it('keeps Horizon closed to anonymous visitors', function (): void {
    get('/horizon')->assertForbidden();
});
