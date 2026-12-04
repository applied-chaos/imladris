<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\ObservationScene;

it('edits attributes against a version, recomputing the name and key', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01', 'os' => 'Windows']);

    $s->analyst->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => 1, 'name' => 'FS-01.corp', 'os' => 'Windows Server 2022'])
        ->assertOk()->assertJsonPath('name', 'FS-01.corp')->assertJsonPath('attributes.os', 'Windows Server 2022')->assertJsonPath('version', 2);
    expect(DB::table('observations')->value('natural_key'))->toBe('fs-01.corp');
});

it('answers 409 with the current Observation when the version is stale', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->analyst->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => 1, 'os' => 'Linux'])->assertOk();

    $s->lead->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => 1, 'os' => 'BSD'])
        ->assertConflict()->assertJsonPath('current.version', 2)->assertJsonPath('current.attributes.os', 'Linux');
    $s->lead->patch("/api/incidents/INC-0001/observations/{$host}", ['os' => 'BSD'])->assertUnprocessable();
});

it('refuses edits that take another Observation\'s key, name fields the kind lacks, or break its rules', function (): void {
    $s = ObservationScene::make();
    $one = $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'fs-02']);
    $file = $s->record('file', ['path' => '/tmp/x']);

    $s->analyst->patch("/api/incidents/INC-0001/observations/{$one}", ['version' => 1, 'name' => 'FS-02'])->assertConflict();
    $s->analyst->patch("/api/incidents/INC-0001/observations/{$one}", ['version' => 1, 'address' => '10.0.0.1'])->assertUnprocessable();
    $s->analyst->patch("/api/incidents/INC-0001/observations/{$file}", ['version' => 1, 'path' => null])->assertUnprocessable();
    $s->viewer->patch("/api/incidents/INC-0001/observations/{$one}", ['version' => 1, 'os' => 'x'])->assertForbidden();
    expect(DB::table('observations')->where('code', $one)->value('version'))->toBe(1);
});

it('moves a Service to another Host and clears optional fields', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'a']);
    $b = $s->record('host', ['name' => 'b']);
    $service = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $a, 'product' => 'OpenSSH']);

    $s->analyst->patch("/api/incidents/INC-0001/observations/{$service}", ['version' => 1, 'host' => $b, 'product' => null])
        ->assertOk()->assertJsonPath('attributes.host', $b)->assertJsonPath('attributes.product', '');
});

it('shows an Observation with its Relationships and Citations, tombstones included', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->get("observations/{$host}")->assertOk()->assertJsonPath('code', $host)
        ->assertJsonPath('outgoing', [])->assertJsonPath('incoming', [])->assertJsonPath('citations', []);
    $s->get('observations/HO-099')->assertNotFound();
    $s->outsider->get("/api/incidents/INC-0001/observations/{$host}")->assertNotFound();
});
