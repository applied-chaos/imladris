<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Tests\Support\Api;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;

it('answers a non-Admin 403 before validating Admin-only bodies, and still 422s an Admin', function (): void {
    $admin = Api::as(Principal::factory()->admin()->create());
    $person = Api::as(Principal::factory()->create());

    $person->post('/api/v1/settings/allowlist', [])->assertForbidden();
    $admin->post('/api/v1/settings/allowlist', [])->assertUnprocessable();
});

it('answers 403 before validating incident-bound bodies and 422s a holder of the capability', function (): void {
    FakeObjectStore::install();
    $incident = Incidents::create();
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $reader = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));

    foreach (['sub-incidents', 'grants', 'evidence', 'evidence/by-uri', 'observations', 'observations/bulk', 'assertions'] as $path) {
        $reader->post("/api/v1/incidents/{$incident->reference}/{$path}", [])->assertForbidden();
        $investigator->post("/api/v1/incidents/{$incident->reference}/{$path}", [])->assertUnprocessable();
    }
});
