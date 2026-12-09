<?php

declare(strict_types=1);

use App\Models\Principal;
use Tests\Support\Api;

it('answers a non-Admin 403 before validating Admin-only bodies, and still 422s an Admin', function (): void {
    $admin = Api::as(Principal::factory()->admin()->create());
    $person = Api::as(Principal::factory()->create());

    $person->post('/api/v1/settings/allowlist', [])->assertForbidden();
    $admin->post('/api/v1/settings/allowlist', [])->assertUnprocessable();
});
