<?php

declare(strict_types=1);

use Tests\Support\ObservationScene;

const OBS = '/api/incidents/INC-0001/observations';

it('records an Autonomous System keyed by its number', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBS, ['kind' => 'autonomous_system', 'number' => 64496, 'name' => 'EXAMPLE-NET', 'rir' => 'RIPE NCC'])
        ->assertCreated()
        ->assertJsonPath('code', 'AS-001')
        ->assertJsonPath('name', 'AS64496')
        ->assertJsonPath('attributes.number', 64496)
        ->assertJsonPath('attributes.name', 'EXAMPLE-NET')
        ->assertJsonPath('attributes.rir', 'RIPE NCC');

    $s->analyst->post(OBS, ['kind' => 'autonomous_system', 'number' => '64496'])->assertConflict();
    $s->analyst->post(OBS, ['kind' => 'autonomous_system', 'number' => 4294967295])->assertCreated()->assertJsonPath('code', 'AS-002');
});

it('refuses a missing or out of range AS number', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBS, ['kind' => 'autonomous_system'])->assertUnprocessable()->assertJsonValidationErrors('number');
    $s->analyst->post(OBS, ['kind' => 'autonomous_system', 'number' => -1])->assertUnprocessable()->assertJsonValidationErrors('number');
    $s->analyst->post(OBS, ['kind' => 'autonomous_system', 'number' => 4294967296])->assertUnprocessable()->assertJsonValidationErrors('number');
});

it('joins an IP Address or Network to an Autonomous System with belongs-to, nothing else', function (): void {
    $s = ObservationScene::make();
    $as = $s->record('autonomous_system', ['number' => 64496]);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $net = $s->record('network', ['cidr' => '203.0.113.0/24']);
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'belongs-to', 'source' => $ip, 'target' => $as])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'belongs-to', 'source' => $net, 'target' => $as])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'belongs-to', 'source' => $host, 'target' => $as])->assertUnprocessable();
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'belongs-to', 'source' => $ip, 'target' => $net])->assertCreated();
});

it('takes infrastructure types on IP Address, Domain Name and Host, validated and deduplicated', function (): void {
    $s = ObservationScene::make();

    $ip = $s->analyst->post(OBS, ['kind' => 'ip_address', 'address' => '198.51.100.7', 'infrastructure_types' => ['command-and-control', 'staging', 'staging']])
        ->assertCreated();
    expect($ip->json('attributes.infrastructure_types'))->toBe(['command-and-control', 'staging']);
    $s->analyst->post(OBS, ['kind' => 'domain_name', 'name' => 'evil.example', 'infrastructure_types' => ['phishing']])->assertCreated();
    $s->analyst->post(OBS, ['kind' => 'host', 'name' => 'relay-1', 'infrastructure_types' => ['anonymization']])->assertCreated();

    $s->analyst->post(OBS, ['kind' => 'ip_address', 'address' => '198.51.100.8', 'infrastructure_types' => ['victim']])
        ->assertUnprocessable()->assertJsonValidationErrors('infrastructure_types.0');
    $s->analyst->post(OBS, ['kind' => 'network', 'cidr' => '10.0.0.0/8', 'infrastructure_types' => ['staging']])->assertUnprocessable();
});

it('edits infrastructure types like any attribute', function (): void {
    $s = ObservationScene::make();
    $ip = $s->record('ip_address', ['address' => '198.51.100.7', 'infrastructure_types' => ['staging']]);

    $s->analyst->patch(OBS."/{$ip}", ['version' => 1, 'infrastructure_types' => ['exfiltration']])
        ->assertOk()->assertJsonPath('attributes.infrastructure_types', ['exfiltration']);
    $s->analyst->patch(OBS."/{$ip}", ['version' => 2, 'infrastructure_types' => []])
        ->assertOk()->assertJsonMissingPath('attributes.infrastructure_types');
});
