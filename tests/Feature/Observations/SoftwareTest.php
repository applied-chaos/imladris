<?php

declare(strict_types=1);

use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const SW_URL = '/api/incidents/INC-0001/observations';

it('records Software with a SW code and edits it', function (): void {
    $s = ObservationScene::make();

    $created = $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2', 'languages' => ['C']])
        ->assertCreated()
        ->assertJsonPath('code', 'SW-001')
        ->assertJsonPath('kind', 'software')
        ->assertJsonPath('name', 'OpenSSH 9.2')
        ->assertJsonPath('attributes.vendor', 'OpenBSD')
        ->assertJsonPath('attributes.languages', ['C']);

    $s->analyst->patch(SW_URL.'/SW-001', ['version' => $created->json('version'), 'swid' => 'tag:openbsd.org,2023:openssh'])
        ->assertOk()
        ->assertJsonPath('attributes.swid', 'tag:openbsd.org,2023:openssh');
});

it('keys Software on the CPE, lower-cased, else on vendor, name and version with whitespace collapsed', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'OpenSSH', 'cpe' => 'cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*'])->assertCreated();
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'Other name', 'cpe' => 'CPE:2.3:A:OpenBSD:OpenSSH:9.2:*:*:*:*:*:*:*'])
        ->assertConflict()->assertJsonPath('message', 'Already recorded in this Incident as SW-001.');

    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'Apache  HTTP   Server', 'vendor' => 'Apache', 'product_version' => '2.4.58'])->assertCreated();
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'apache http server', 'vendor' => 'APACHE', 'product_version' => '2.4.58'])->assertConflict();
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'Apache HTTP Server', 'vendor' => 'Apache', 'product_version' => '2.4.59'])->assertCreated();
});

it('validates the CPE and refuses a host', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'x', 'cpe' => 'cpe:/a:openbsd:openssh:9.2'])
        ->assertUnprocessable()->assertJsonValidationErrors('cpe');
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'x', 'cpe' => 'cpe:2.3:a:openbsd'])
        ->assertUnprocessable()->assertJsonValidationErrors('cpe');
    $s->analyst->post(SW_URL, ['kind' => 'software'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->analyst->post(SW_URL, ['kind' => 'software', 'name' => 'x', 'host' => $host])->assertUnprocessable();
});

it('lists and searches Software', function (): void {
    $s = ObservationScene::make();
    $s->record('software', ['name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2']);
    $s->record('host', ['name' => 'fs-01']);

    expect(Json::column($s->get('observations?kind=software'), 'code'))->toBe(['SW-001']);
    expect(Json::column($s->get('observations?q=openssh'), 'code'))->toBe(['SW-001']);
});

it('imports Software through a bundle and matches it on a rerun', function (): void {
    $s = ObservationScene::make();
    $records = [['type' => 'observation', 'id' => 'sw1', 'data' => ['kind' => 'software', 'name' => 'OpenSSH', 'cpe' => 'cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*']]];
    $bundle = Bundles::make($records);

    Bundles::push($s->analyst, $bundle)->assertCreated();
    $s->analyst->get(SW_URL.'/SW-001')->assertOk()->assertJsonPath('kind', 'software');
    expect(Json::column($s->get('observations?kind=software'), 'code'))->toBe(['SW-001']);

    Bundles::push($s->analyst, Bundles::make($records, 'again'))->assertCreated();
    expect(Json::column($s->get('observations?kind=software'), 'code'))->toBe(['SW-001']);
});

it('stores an Exposure whose weakness overflows the key column and still dedupes it', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $weakness = str_repeat('unauthenticated remote write ', 40);

    $s->analyst->post(SW_URL, ['kind' => 'exposure', 'target' => $host, 'weakness' => $weakness])->assertCreated();
    $s->analyst->post(SW_URL, ['kind' => 'exposure', 'target' => $host, 'weakness' => strtoupper($weakness)])->assertConflict();
    $s->analyst->post(SW_URL, ['kind' => 'exposure', 'target' => $host, 'weakness' => $weakness.'x'])->assertCreated();
});
