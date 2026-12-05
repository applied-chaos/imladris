<?php

declare(strict_types=1);

use App\Bundles\BundleBuilder;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Records\AuditRows;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\ReferencingKind;

/** @return array{0: ObservationScene, 1: Incident, 2: Principal} */
function referenceScene(): array
{
    ReferencingKind::install();
    $s = ObservationScene::make();

    return [$s, Incident::query()->where('code', 'INC-0001')->firstOrFail(), Principal::query()->where('username', 'analyst')->firstOrFail()];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function recordIdentity(Incident $incident, Principal $author, array $attributes): Observation
{
    return app(Observations::class)->record($incident, Kind::Identity, $attributes, $author);
}

/**
 * @param  array<string, mixed>  $attributes
 * @return list<string> the fields refused
 */
function identityErrors(Incident $incident, Principal $author, array $attributes): array
{
    try {
        recordIdentity($incident, $author, ['name' => 'x', ...$attributes]);
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** @return list<string> */
function storedMembers(Observation $o): array
{
    return array_values(DB::table('observation_references')->join('observations as r', 'r.id', '=', 'observation_references.referenced_id')
        ->where('observation_references.observation_id', $o->id)->where('observation_references.field', 'members')->orderBy('observation_references.position')->pluck('r.code')->map(static fn (mixed $code): string => is_string($code) ? $code : '')->all());
}

it('writes single and list references as rows and shows them by code', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);

    $o = recordIdentity($incident, $analyst, ['name' => 'ops', 'owner' => $a, 'members' => [$b, $ip, $a]]);

    expect(storedMembers($o))->toBe([$b, $ip, $a])
        ->and($o->facts())->toEqual(['name' => 'ops', 'owner' => $a, 'members' => [$b, $ip, $a]])
        ->and(DB::table('observation_references')->where('observation_id', $o->id)->count())->toBe(4);
    $shown = $s->get("observations/{$o->code}")->assertOk();
    expect($shown->json('attributes'))->toBe(['name' => 'ops', 'owner' => $a, 'members' => [$b, $ip, $a]]);
});

it('refuses a reference of the wrong kind, a missing one and a repeat in a list', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    $host = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    expect(identityErrors($incident, $analyst, ['owner' => $ip]))->toContain('owner')
        ->and(identityErrors($incident, $analyst, ['members' => ['HO-099']]))->toContain('members.0')
        ->and(identityErrors($incident, $analyst, ['members' => [$host, $host]]))->toContain('members.1')
        ->and(Observation::query()->where('kind', 'identity')->count())->toBe(0);
});

it('bumps the version when only a reference changes, and not when nothing does', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $o = recordIdentity($incident, $analyst, ['name' => 'ops', 'members' => [$a]]);
    $service = app(Observations::class);

    $same = $service->edit($incident, $o, 1, ['members' => [$a]], $analyst);
    expect($same->version)->toBe(1);

    $edited = $service->edit($incident, $o, 1, ['members' => [$a, $b]], $analyst);
    expect($edited->version)->toBe(2)->and(storedMembers($edited))->toBe([$a, $b]);

    $cleared = $service->edit($incident, $edited, 2, ['members' => []], $analyst);
    expect($cleared->version)->toBe(3)->and(storedMembers($cleared))->toBe([]);
});

it('carries references by code in the audit snapshot and History', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $o = recordIdentity($incident, $analyst, ['name' => 'ops', 'owner' => $a, 'members' => [$a]]);
    app(Observations::class)->edit($incident, $o, 1, ['owner' => $b, 'members' => [$a, $b]], $analyst);

    $rows = DB::table('audit_log')->where('entity_id', $o->id)->orderBy('sequence')->get()->all();
    $references = static fn (stdClass $row, string $side): mixed => AuditRows::snapshot($row->{$side})['references'] ?? null;
    expect($references($rows[0], 'after'))->toEqual(['members' => [$a], 'owner' => $a])
        ->and($references($rows[1], 'before'))->toEqual(['members' => [$a], 'owner' => $a])
        ->and($references($rows[1], 'after'))->toEqual(['members' => [$a, $b], 'owner' => $b]);

    $history = $s->get("observations/{$o->code}/history")->assertOk();
    $changes = Parsed::rows(Json::rows($history, 'entries')[0], 'changes');
    expect(array_column($changes, 'after', 'field'))->toMatchArray(['owner' => $b, 'members' => "{$a}, {$b}"]);
});

it('repoints references on Merge, merges referrers that then collide, and reverses exactly', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    ObservationScene::evidence();
    $survivor = $s->record('host', ['name' => 'fs-01']);
    $absorbed = $s->record('host', ['name' => 'fs-01.corp']);
    $other = $s->record('host', ['name' => 'dc-01']);
    $plain = recordIdentity($incident, $analyst, ['name' => 'ops', 'owner' => $other, 'members' => [$other, $absorbed]]);
    $both = recordIdentity($incident, $analyst, ['name' => 'both', 'members' => [$absorbed, $survivor]]);
    $mine = recordIdentity($incident, $analyst, ['name' => 'twin', 'owner' => $survivor]);
    $theirs = recordIdentity($incident, $analyst, ['name' => 'twin', 'owner' => $absorbed]);
    $before = DB::table('observation_references')->orderBy('observation_id')->orderBy('field')->orderBy('position')->get(['observation_id', 'field', 'position', 'referenced_id'])->map(fn ($r): array => (array) $r)->all();

    $body = [...ObservationScene::mergeVersions($absorbed, $survivor), 'into' => $survivor, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4', 'excerpt' => 'same serial']]];
    $preview = $s->get("observations/{$absorbed}/merge-preview?into={$survivor}")->assertOk();
    $moves = array_column(Json::rows($preview, 'moves'), null, 'name');
    expect($moves['typed_references'])->toMatchArray(['count' => 3])->and(Parsed::rows($moves['typed_references'], 'collisions'))->toBe([['absorbed' => $theirs->code, 'survivor' => $mine->code]]);

    $merge = $s->analyst->post("/api/incidents/INC-0001/observations/{$absorbed}/merge", $body)->assertCreated();

    expect(storedMembers($plain->refresh()))->toBe([$other, $survivor])
        ->and(storedMembers($both->refresh()))->toBe([$survivor])
        ->and($theirs->refresh()->merged_into_id)->toBe($mine->id)
        ->and(DB::table('observation_references')->where('referenced_id', Observation::query()->where('code', $absorbed)->value('id'))->count())->toBe(1);

    $s->analyst->post('/api/incidents/INC-0001/merges/'.Json::string($merge, 'id').'/reverse')->assertOk();

    $after = DB::table('observation_references')->orderBy('observation_id')->orderBy('field')->orderBy('position')->get(['observation_id', 'field', 'position', 'referenced_id'])->map(fn ($r): array => (array) $r)->all();
    expect($after)->toBe($before)->and($theirs->refresh()->merged_into_id)->toBeNull();
});

it('round-trips references through a bundle and its export', function (): void {
    [$s] = referenceScene();
    $bundle = Bundles::make([
        ['type' => 'observation', 'id' => 'g1', 'data' => ['kind' => 'identity', 'name' => 'ops', 'owner' => 'h1', 'members' => ['h2', 'h1']]],
        Bundles::host('h1', 'fs-01'),
        Bundles::host('h2', 'fs-02'),
    ]);

    Bundles::push($s->analyst, $bundle)->assertCreated();

    $group = Observation::query()->where('kind', 'identity')->firstOrFail();
    expect($group->facts())->toBe(['name' => 'ops', 'owner' => 'HO-001', 'members' => ['HO-002', 'HO-001']]);

    $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();
    $exported = app(BundleBuilder::class)->build($incident);
    $record = array_values(array_filter($exported['records'], static fn (array $r): bool => Parsed::str(Parsed::map($r, 'data'), 'kind') === 'identity'))[0];
    expect($record['data'])->toBe(['kind' => 'identity', 'name' => 'ops', 'owner' => 'x:HO-001', 'members' => ['x:HO-002', 'x:HO-001']]);

    $s->lead->post('/api/incidents', ['title' => 'Restored'])->assertCreated()->assertJsonPath('code', 'INC-0002');
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($exported, JSON_THROW_ON_ERROR))->assertCreated();
    $copy = Observation::query()->where('incident_id', '!=', $incident->id)->where('kind', 'identity')->firstOrFail();
    expect($copy->facts())->toBe($group->facts())
        ->and(app(BundleBuilder::class)->build(Incident::query()->where('code', 'INC-0002')->firstOrFail())['records'])->toBe($exported['records']);
});

it('draws typed references in the graph and walks across them', function (): void {
    [$s, $incident, $analyst] = referenceScene();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $o = recordIdentity($incident, $analyst, ['name' => 'ops', 'owner' => $a, 'members' => [$b]]);

    $r = $s->viewer->get("/api/incidents/INC-0001/graph?root={$a}&depth=2")->assertOk();

    expect(array_column(Json::rows($r, 'nodes'), 'code'))->toBe([$a, $o->code, $b])
        ->and(Json::rows($r, 'references'))->toBe([
            ['source' => $o->code, 'field' => 'members', 'target' => $b],
            ['source' => $o->code, 'field' => 'owner', 'target' => $a],
        ])
        ->and(Json::rows($r, 'edges'))->toBe([]);
});
