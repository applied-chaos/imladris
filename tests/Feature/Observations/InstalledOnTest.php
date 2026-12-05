<?php

declare(strict_types=1);

use App\Observations\Kind;
use App\Observations\RelationshipType;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/** @return array<string, mixed> */
function softwareRelationship(string $source, string $target, string $type = 'installed-on'): array
{
    return ['type' => $type, 'source' => $source, 'target' => $target, 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 3', 'excerpt' => 'dpkg -l']]];
}

it('allows the Software pairs', function (): void {
    expect(RelationshipType::InstalledOn->value)->toBe('installed-on')
        ->and(RelationshipType::InstalledOn->allows(Kind::Software, Kind::Host))->toBeTrue()
        ->and(RelationshipType::InstalledOn->allows(Kind::Host, Kind::Software))->toBeFalse()
        ->and(RelationshipType::Uses->allows(Kind::ThreatActor, Kind::Software))->toBeTrue()
        ->and(RelationshipType::Exploits->allows(Kind::Software, Kind::Exposure))->toBeTrue();
});

it('records and withdraws installed-on, cited and reviewed like other Relationships', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $sw = $s->record('software', ['name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2']);
    $host = $s->record('host', ['name' => 'fs-01']);

    $created = $s->analyst->post('/api/incidents/INC-0001/relationships', softwareRelationship($sw, $host))->assertCreated();
    $code = Json::string($created, 'code');
    $s->analyst->post('/api/incidents/INC-0001/relationships', softwareRelationship($host, $sw))->assertUnprocessable();

    $version = Json::int($created, 'version');
    $s->analyst->delete("/api/incidents/INC-0001/relationships/{$code}?version={$version}")->assertNoContent();
    expect(DB::table('relationships')->where('code', $code)->whereNotNull('deleted_at')->exists())->toBeTrue();
});

it('names the Software behind a Service and carries it through Merge and reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $survivor = $s->record('software', ['name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2']);
    $absorbed = $s->record('software', ['name' => 'openssh server', 'vendor' => 'OpenBSD', 'product_version' => '9.2p1']);
    $host = $s->record('host', ['name' => 'fs-01']);
    $service = $s->record('service', ['protocol' => 'tcp', 'port' => 22, 'host' => $host, 'software' => $absorbed]);

    $shown = $s->get("observations/{$service}")->assertOk();
    expect($shown->json('attributes.software'))->toBe($absorbed);

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'service', 'protocol' => 'tcp', 'port' => 80, 'host' => $host, 'software' => $host])->assertUnprocessable();

    $body = [...ObservationScene::mergeVersions($absorbed, $survivor), 'into' => $survivor, 'resolutions' => ['name' => 'survivor', 'product_version' => 'survivor'], 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4', 'excerpt' => 'same product']]];
    $merge = $s->analyst->post("/api/incidents/INC-0001/observations/{$absorbed}/merge", $body)->assertCreated();
    expect($s->get("observations/{$service}")->json('attributes.software'))->toBe($survivor);

    $s->analyst->post('/api/incidents/INC-0001/merges/'.Json::string($merge, 'id').'/reverse')->assertOk();
    expect($s->get("observations/{$service}")->json('attributes.software'))->toBe($absorbed);
});
