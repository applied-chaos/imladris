<?php

declare(strict_types=1);

use App\Models\Principal;
use Tests\Support\Api;

it('opens an Incident with a code, system default markings and the caller as Lead', function (): void {
    $jess = Api::as(Principal::factory()->create(['username' => 'j.okafor']));

    $jess->post('/api/incidents', ['title' => 'Finance intrusion', 'summary' => 'Reported by IT'])
        ->assertCreated()
        ->assertJson([
            'code' => 'INC-0001',
            'title' => 'Finance intrusion',
            'status' => 'open',
            'your_role' => 'lead',
            'default_tlp' => 'AMBER',
            'default_pap' => 'AMBER',
            'version' => 1,
        ]);

    $jess->post('/api/incidents', ['title' => 'Second'])->assertCreated()->assertJson(['code' => 'INC-0002']);
    $jess->get('/api/incidents/INC-0001')->assertOk()->assertJson(['title' => 'Finance intrusion']);
    expect($jess->get('/api/incidents')->json())->toHaveCount(2);
});
