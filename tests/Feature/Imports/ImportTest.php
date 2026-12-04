<?php

declare(strict_types=1);

use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

const IMPORTS = '/api/incidents/INC-0001/imports';

/** @param array<string, mixed> $bundle */
function pushBundle(ObservationScene $s, array $bundle, bool $agent = false): Illuminate\Testing\TestResponse
{
    return ($agent ? $s->agent : $s->analyst)->postRaw(IMPORTS, json_encode($bundle, JSON_THROW_ON_ERROR));
}

it('serves the published Import Bundle schema', function (): void {
    $s = ObservationScene::make();

    $s->viewer->get('/api/import-bundle/schema')->assertOk()
        ->assertJsonPath('properties.bundle_version.enum', ['1.0', '1.2', '1.3', '2.0'])
        ->assertJsonPath('$defs.ObservationRecord.properties.tlp.default', null);
});

it('loads a small bundle inline as one Import', function (): void {
    $s = ObservationScene::make();

    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')]))
        ->assertCreated()
        ->assertJsonPath('already_imported', false)
        ->assertJsonPath('batch.code', 'IM-001')
        ->assertJsonPath('batch.status', 'succeeded')
        ->assertJsonPath('batch.source', 'EDR export')
        ->assertJsonPath('batch.created', 2)
        ->assertJsonPath('batch.author', 'analyst');

    $s->get('observations')->assertOk()->assertJsonCount(2);
});
