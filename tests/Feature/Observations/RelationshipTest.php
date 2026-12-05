<?php

declare(strict_types=1);

use App\Observations\Kind;
use App\Observations\RelationshipType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const REL = '/api/incidents/INC-0001/relationships';

/** @return array{0: ObservationScene, 1: string, 2: string} a scene with a Domain Name, an IP Address and EV-001 */
function domainAndIp(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();

    return [$s, $s->record('domain_name', ['name' => 'evil.example']), $s->record('ip_address', ['address' => '203.0.113.9'])];
}

it('records a typed, directed Relationship with a time window, Confidence and Citations', function (): void {
    [$s, $d, $ip] = domainAndIp();

    $made = $s->analyst->post(REL, [
        'type' => 'resolves-to', 'source' => $d, 'target' => $ip,
        'start_time' => '2026-12-01T10:00:00Z', 'stop_time' => '2026-12-02T10:00:00Z',
        'confidence' => 75, 'description' => 'passive DNS',
        'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4']],
    ])->assertCreated()
        ->assertJsonPath('code', 'RL-001')->assertJsonPath('type', 'resolves-to')
        ->assertJsonPath('source.code', $d)->assertJsonPath('target.code', $ip)
        ->assertJsonPath('confidence_label', 'high')->assertJsonPath('review_state', 'accepted')
        ->assertJsonPath('created_by', 'analyst')->assertJsonPath('citations.0.locator', 'row 4');
    expect(Json::string($made, 'start_time'))->toStartWith('2026-12-01T10:00:00');

    $s->get('relationships')->assertOk()->assertJsonCount(1);
    $s->get('relationships/RL-001')->assertOk()->assertJsonPath('source.name', 'evil.example');
    $s->get("observations/{$d}")->assertJsonCount(1, 'outgoing');
});

it('starts an Agent Relationship proposed', function (): void {
    [$s, $d, $ip] = domainAndIp();

    $s->agent->post(REL, ['type' => 'resolves-to', 'source' => $d, 'target' => $ip])->assertCreated()->assertJsonPath('review_state', 'proposed');
});

it('lists the vocabulary with the kinds each type joins', function (): void {
    [$s] = domainAndIp();

    $types = Json::rows($s->get('relationship-types')->assertOk(), null);
    $byName = array_column($types, null, 'name');
    expect($byName['resolves-to']['pairs'])->toBe([['domain_name', 'ip_address'], ['domain_name', 'domain_name']])
        ->and($byName['related-to']['pairs'])->toBeNull()
        ->and($byName)->toHaveKeys(['attributed-to', 'uses', 'targets', 'exploits', 'compromises', 'belongs-to', 'communicates-with', 'logged-on-to', 'found-on', 'installed-on', 'assigned-to', 'authenticated-as', 'derived-from']);
});

it('refuses unknown types, wrong kinds, the same end twice, a backwards window and duplicate-of', function (): void {
    [$s, $d, $ip] = domainAndIp();

    $s->analyst->post(REL, ['type' => 'loves', 'source' => $d, 'target' => $ip])->assertUnprocessable()->assertJsonValidationErrors('type');
    $s->analyst->post(REL, ['type' => 'resolves-to', 'source' => $ip, 'target' => $d])->assertUnprocessable()->assertJsonValidationErrors('type');
    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $d, 'target' => $d])->assertUnprocessable();
    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $d, 'target' => 'HO-099'])->assertUnprocessable()->assertJsonValidationErrors('target');
    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $d, 'target' => $ip, 'start_time' => '2026-12-02T00:00:00Z', 'stop_time' => '2026-12-01T00:00:00Z'])
        ->assertUnprocessable()->assertJsonValidationErrors('stop_time');
    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $d, 'target' => $ip, 'confidence' => 101])->assertUnprocessable();
    $s->analyst->post(REL, ['type' => 'duplicate-of', 'source' => $d, 'target' => $d])->assertUnprocessable();
    expect(DB::table('relationships')->count())->toBe(0);
});

it('refuses pending Evidence as a Citation and records nothing', function (): void {
    [$s, $d, $ip] = domainAndIp();

    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $d, 'target' => $ip, 'citations' => [['evidence' => 'EV-009']]])
        ->assertUnprocessable()->assertJsonValidationErrors('citations.0.evidence');
    expect(DB::table('relationships')->count())->toBe(0);
});

it('filters by Observation and cites and uncites by version', function (): void {
    [$s, $d, $ip] = domainAndIp();
    $other = $s->record('ip_address', ['address' => '198.51.100.1']);
    $s->analyst->post(REL, ['type' => 'resolves-to', 'source' => $d, 'target' => $ip])->assertCreated();
    $s->analyst->post(REL, ['type' => 'related-to', 'source' => $ip, 'target' => $other])->assertCreated();

    $s->get("relationships?observation={$d}")->assertJsonCount(1);
    $s->get("relationships?observation={$ip}")->assertJsonCount(2);

    $cited = $s->analyst->post(REL.'/RL-001/citations', ['evidence' => 'EV-001', 'stance' => 'refutes', 'excerpt' => 'no'])->assertCreated()->assertJsonPath('stance', 'refutes');
    $id = Json::string($cited, 'id');
    $s->get('relationships/RL-001')->assertJsonCount(1, 'citations');
    $s->analyst->delete(REL."/RL-001/citations/{$id}")->assertUnprocessable();
    $s->analyst->delete(REL."/RL-001/citations/{$id}?version=7")->assertConflict()->assertJsonPath('current.id', $id);
    $s->analyst->delete(REL."/RL-001/citations/{$id}?version=1")->assertNoContent();
    $s->get('relationships/RL-001')->assertJsonCount(0, 'citations');
});

it('withdraws a Relationship by version and withdraws its Citations with it', function (): void {
    [$s, $d, $ip] = domainAndIp();
    $s->analyst->post(REL, ['type' => 'resolves-to', 'source' => $d, 'target' => $ip, 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->delete(REL.'/RL-001')->assertUnprocessable();
    $s->analyst->delete(REL.'/RL-001?version=4')->assertConflict()->assertJsonPath('current.code', 'RL-001');
    $s->analyst->delete(REL.'/RL-001?version=1')->assertNoContent();
    $s->get('relationships/RL-001')->assertNotFound();
    $s->get('relationships')->assertJsonCount(0);
    expect(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('audit_log')->where('entity_type', 'relationships')->where('action', 'deleted')->count())->toBe(1);
    $s->analyst->post(REL, ['type' => 'resolves-to', 'source' => $d, 'target' => $ip])->assertCreated()->assertJsonPath('code', 'RL-002');
});

it('keeps Relationships to people who can write and members who can read', function (): void {
    [$s, $d, $ip] = domainAndIp();
    $body = ['type' => 'resolves-to', 'source' => $d, 'target' => $ip];

    $s->viewer->post(REL, $body)->assertForbidden();
    $s->outsider->post(REL, $body)->assertNotFound();
    $s->analyst->post(REL, $body)->assertCreated();
    $s->viewer->delete(REL.'/RL-001?version=1')->assertForbidden();
    $s->viewer->get(REL)->assertOk();
    $s->outsider->get(REL)->assertNotFound();
});

it('hides the locator and excerpt of Restricted Evidence from members not named', function (): void {
    [$s, $d, $ip] = domainAndIp();
    $s->analyst->post(REL, ['type' => 'resolves-to', 'source' => $d, 'target' => $ip, 'citations' => [['evidence' => 'EV-001', 'locator' => 'secret row', 'excerpt' => 'secret']]])->assertCreated();
    $evidence = DB::table('evidence')->where('code', 'EV-001')->value('id');
    $analyst = DB::table('principals')->where('username', 'analyst')->value('id');
    DB::table('evidence_named_members')->insert(['id' => (string) Str::uuid(), 'incident_id' => DB::table('incidents')->value('id'), 'evidence_id' => $evidence, 'principal_id' => $analyst, 'version' => 1, 'author_id' => $analyst, 'created_at' => now(), 'updated_at' => now()]);

    $s->get('relationships/RL-001')->assertJsonPath('citations.0.restricted', true)->assertJsonPath('citations.0.locator', '');
    $s->get('relationships/RL-001', $s->analyst)->assertJsonPath('citations.0.locator', 'secret row');
});

it('joins the delivery, C2 and containment pairs and nothing else', function (): void {
    expect(RelationshipType::Drops->allows(Kind::File, Kind::File))->toBeTrue()
        ->and(RelationshipType::Drops->allows(Kind::Host, Kind::File))->toBeFalse()
        ->and(RelationshipType::BeaconsTo->allows(Kind::Host, Kind::DomainName))->toBeTrue()
        ->and(RelationshipType::BeaconsTo->allows(Kind::IpAddress, Kind::Host))->toBeFalse()
        ->and(RelationshipType::ExfiltratesTo->allows(Kind::Host, Kind::IpAddress))->toBeTrue()
        ->and(RelationshipType::ExfiltratesTo->allows(Kind::File, Kind::IpAddress))->toBeFalse()
        ->and(RelationshipType::Impersonates->allows(Kind::DomainName, Kind::Identity))->toBeTrue()
        ->and(RelationshipType::Compromises->allows(Kind::File, Kind::IpAddress))->toBeTrue()
        ->and(RelationshipType::ResolvesTo->allows(Kind::DomainName, Kind::DomainName))->toBeTrue()
        ->and(RelationshipType::VariantOf->allows(Kind::File, Kind::File))->toBeTrue();
});
