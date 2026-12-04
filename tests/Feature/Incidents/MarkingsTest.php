<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Records\AuditEntry;
use Tests\Support\Api;

it('defaults new Incidents to AMBER/AMBER until an Admin changes the system default', function (): void {
    $admin = Api::as(Principal::factory()->admin()->create(['username' => 'root']));
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));

    $admin->get('/api/settings')->assertOk()->assertJson(['default_tlp' => 'AMBER', 'default_pap' => 'AMBER', 'version' => 1]);
    $admin->patch('/api/settings', ['version' => 1, 'default_tlp' => 'GREEN', 'default_pap' => 'RED'])->assertOk()->assertJson(['version' => 2]);

    $lead->post('/api/incidents', ['title' => 'A'])->assertJson(['default_tlp' => 'GREEN', 'default_pap' => 'RED']);
    $lead->post('/api/incidents', ['title' => 'B', 'default_tlp' => 'AMBER+STRICT', 'default_pap' => 'CLEAR'])
        ->assertJson(['default_tlp' => 'AMBER+STRICT', 'default_pap' => 'CLEAR']);
    $lead->patch('/api/incidents/INC-0001', ['version' => 1, 'default_tlp' => 'RED'])->assertOk()->assertJson(['default_tlp' => 'RED', 'default_pap' => 'RED']);
});

it('lets only an Admin change system settings, and audits it', function (): void {
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    $admin = Api::as(Principal::factory()->admin()->create(['username' => 'root']));

    $lead->get('/api/settings')->assertOk();
    $lead->patch('/api/settings', ['version' => 1, 'default_tlp' => 'RED'])->assertForbidden();
    $admin->patch('/api/settings', ['version' => 1, 'default_tlp' => 'RED', 'default_pap' => 'nope'])->assertUnprocessable();
    $admin->patch('/api/settings', ['version' => 1, 'default_tlp' => 'RED'])->assertOk();

    $entry = AuditEntry::query()->where('entity_type', 'system_settings')->firstOrFail();
    expect($entry->incident_id)->toBeNull()
        ->and($entry->before)->toMatchArray(['default_tlp' => 'AMBER'])
        ->and($entry->after)->toMatchArray(['default_tlp' => 'RED']);
});
