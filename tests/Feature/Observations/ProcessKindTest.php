<?php

declare(strict_types=1);

use App\Observations\Observation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const PROCESSES = '/api/incidents/INC-0001/observations';

it('records a Process with typed references and a display name', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $image = $s->record('file', ['name' => 'cmd.exe', 'sha256' => str_repeat('a', 64), 'host' => $host]);
    $user = $s->record('user_account', ['account_type' => 'windows-local', 'login' => 'alice']);

    $s->analyst->post(PROCESSES, [
        'kind' => 'process', 'host' => $host, 'image' => $image, 'user' => $user, 'pid' => 4242, 'process_guid' => '{ABC-1}',
        'created_time' => '2026-11-28T02:00:00+01:00', 'command_line' => '"C:\Windows\System32\cmd.exe" /c whoami', 'cwd' => 'C:\Users\alice', 'integrity_level' => 'High',
    ])->assertCreated()
        ->assertJsonPath('code', 'PR-001')
        ->assertJsonPath('name', 'cmd.exe (4242)')
        ->assertJsonPath('attributes.image', $image)
        ->assertJsonPath('attributes.user', $user)
        ->assertJsonPath('attributes.pid', 4242)
        ->assertJsonPath('attributes.created_time', '2026-11-28T01:00:00.000Z');
});

it('keys a Process by guid, else pid and time, else image, command line and time', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $other = $s->record('host', ['name' => 'ws-08']);
    $image = $s->record('file', ['name' => 'a.exe', 'sha256' => str_repeat('a', 64), 'host' => $host]);
    $at = '2026-11-28T01:00:00Z';

    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'process_guid' => 'AbC', 'pid' => 1])->assertCreated();
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'process_guid' => 'abc', 'pid' => 2])->assertConflict();
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $other, 'process_guid' => 'abc'])->assertCreated();

    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'pid' => 7, 'created_time' => $at])->assertCreated();
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'pid' => 7, 'created_time' => '2026-11-28T02:00:00+01:00', 'cwd' => 'x'])->assertConflict();
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'pid' => 7, 'created_time' => '2026-11-28T01:00:01Z'])->assertCreated();

    $body = ['kind' => 'process', 'host' => $host, 'image' => $image, 'command_line' => 'a.exe -x', 'created_time' => $at];
    $s->analyst->post(PROCESSES, $body)->assertCreated();
    $s->analyst->post(PROCESSES, $body)->assertConflict();
    $s->analyst->post(PROCESSES, [...$body, 'command_line' => 'a.exe -y'])->assertCreated();
});

it('refuses a Process without guid or time, without a Host, with a negative pid or a naive time', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);

    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'pid' => 1])->assertUnprocessable()->assertJsonValidationErrors('created_time');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'process_guid' => 'g'])->assertUnprocessable()->assertJsonValidationErrors('host');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'process_guid' => 'g', 'pid' => -1])->assertUnprocessable()->assertJsonValidationErrors('pid');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $host, 'created_time' => '2026-11-28T01:00:00'])->assertUnprocessable()->assertJsonValidationErrors('created_time');
});

it('refuses an image or parent on another Host, a wrong kind and a cycle, on create and edit', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'ws-07']);
    $b = $s->record('host', ['name' => 'ws-08']);
    $elsewhere = $s->record('file', ['name' => 'x.exe', 'sha256' => str_repeat('b', 64), 'host' => $b]);
    $loose = $s->record('file', ['name' => 'y.exe', 'sha256' => str_repeat('c', 64)]);
    $foreign = $s->record('process', ['host' => $b, 'process_guid' => 'f']);
    $root = $s->record('process', ['host' => $a, 'process_guid' => 'root']);
    $child = $s->record('process', ['host' => $a, 'process_guid' => 'child', 'parent' => $root]);
    $grandchild = $s->record('process', ['host' => $a, 'process_guid' => 'grand', 'parent' => $child]);
    $version = static fn (string $code): int => Observation::query()->where('code', $code)->firstOrFail()->version;

    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $a, 'process_guid' => 'n1', 'image' => $elsewhere])->assertUnprocessable()->assertJsonValidationErrors('image');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $a, 'process_guid' => 'n2', 'image' => $loose])->assertUnprocessable()->assertJsonValidationErrors('image');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $a, 'process_guid' => 'n3', 'parent' => $foreign])->assertUnprocessable()->assertJsonValidationErrors('parent');
    $s->analyst->post(PROCESSES, ['kind' => 'process', 'host' => $a, 'process_guid' => 'n4', 'parent' => $a])->assertUnprocessable()->assertJsonValidationErrors('parent');

    $s->analyst->patch(PROCESSES."/{$root}", ['version' => $version($root), 'parent' => $root])->assertUnprocessable()->assertJsonValidationErrors('parent');
    $s->analyst->patch(PROCESSES."/{$root}", ['version' => $version($root), 'parent' => $grandchild])->assertUnprocessable()->assertJsonValidationErrors('parent');
    $s->analyst->patch(PROCESSES."/{$grandchild}", ['version' => $version($grandchild), 'image' => $elsewhere])->assertUnprocessable()->assertJsonValidationErrors('image');
    $s->analyst->patch(PROCESSES."/{$root}", ['version' => $version($root), 'command_line' => 'root.exe'])->assertOk()->assertJsonPath('name', 'root.exe');
});

it('edits references of a Process and lets a re-parent stand', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $one = $s->record('process', ['host' => $host, 'process_guid' => 'one']);
    $two = $s->record('process', ['host' => $host, 'process_guid' => 'two', 'parent' => $one]);
    $three = $s->record('process', ['host' => $host, 'process_guid' => 'three']);

    $s->analyst->patch(PROCESSES."/{$two}", ['version' => 1, 'parent' => $three, 'integrity_level' => 'Medium'])->assertOk()
        ->assertJsonPath('attributes.parent', $three)->assertJsonPath('attributes.integrity_level', 'Medium')->assertJsonPath('version', 2);
    $s->analyst->patch(PROCESSES."/{$two}", ['version' => 2, 'parent' => null])->assertOk()->assertJsonPath('attributes.parent', null);
});

it('merges Hosts carrying Processes, repoints parents and collides Processes that become equal, then reverses', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $survivor = $s->record('host', ['name' => 'ws-07']);
    $absorbed = $s->record('host', ['name' => 'ws-07.corp']);
    $mine = $s->record('process', ['host' => $survivor, 'process_guid' => 'same']);
    $theirs = $s->record('process', ['host' => $absorbed, 'process_guid' => 'same']);
    $kid = $s->record('process', ['host' => $absorbed, 'process_guid' => 'kid', 'parent' => $theirs]);
    $before = DB::table('observation_references')->orderBy('observation_id')->orderBy('field')->get(['observation_id', 'field', 'referenced_id'])->map(fn ($r): array => (array) $r)->all();

    $body = [...ObservationScene::mergeVersions($absorbed, $survivor), 'into' => $survivor, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4']]];
    $moves = array_column(Json::rows($s->get("observations/{$absorbed}/merge-preview?into={$survivor}")->assertOk(), 'moves'), 'label', 'name');
    expect($moves['references'])->toContain('Processes');
    $merge = $s->analyst->post("/api/incidents/INC-0001/observations/{$absorbed}/merge", $body)->assertCreated();

    $kidRow = Observation::query()->where('code', $kid)->firstOrFail();
    expect(Observation::query()->where('code', $theirs)->firstOrFail()->merged_into_id)->toBe(Observation::query()->where('code', $mine)->value('id'))
        ->and($kidRow->host_id)->toBe(Observation::query()->where('code', $survivor)->value('id'))
        ->and($kidRow->facts()['parent'])->toBe($mine);

    $s->analyst->post('/api/incidents/INC-0001/merges/'.Json::string($merge, 'id').'/reverse')->assertOk();
    $after = DB::table('observation_references')->orderBy('observation_id')->orderBy('field')->get(['observation_id', 'field', 'referenced_id'])->map(fn ($r): array => (array) $r)->all();
    expect($after)->toBe($before);
});

it('merges two Processes and repoints their children', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'ws-07']);
    $survivor = $s->record('process', ['host' => $host, 'process_guid' => 'a']);
    $absorbed = $s->record('process', ['host' => $host, 'process_guid' => 'b', 'cwd' => 'c:\\']);
    $kid = $s->record('process', ['host' => $host, 'process_guid' => 'kid', 'parent' => $absorbed]);

    $body = [...ObservationScene::mergeVersions($absorbed, $survivor), 'into' => $survivor, 'resolutions' => ['process_guid' => 'survivor'], 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4']]];
    $s->analyst->post("/api/incidents/INC-0001/observations/{$absorbed}/merge", $body)->assertCreated();

    expect(Observation::query()->where('code', $kid)->firstOrFail()->facts()['parent'])->toBe($survivor);
});

it('links an Event to a Process', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $process = $s->record('process', ['host' => $host, 'process_guid' => 'p']);

    $s->analyst->post('/api/incidents/INC-0001/events', ['title' => 'Started', 'description' => 'Started', 'time' => '2026-11-28T01:00:00Z', 'observations' => [$process]])
        ->assertCreated()->assertJsonPath('observations.0.code', $process);
});

it('imports Processes with a parent chain in any order, and refuses a cycle', function (): void {
    $s = ObservationScene::make();
    $proc = static fn (string $id, array $data): array => ['type' => 'observation', 'id' => $id, 'data' => ['kind' => 'process', 'host' => 'h', ...$data]];

    $bundle = Bundles::make([
        $proc('c', ['process_guid' => 'c', 'parent' => 'b', 'image' => 'f', 'user' => 'u']),
        $proc('b', ['process_guid' => 'b', 'parent' => 'a']),
        $proc('a', ['process_guid' => 'a']),
        ['type' => 'observation', 'id' => 'f', 'data' => ['kind' => 'file', 'sha256' => str_repeat('a', 64), 'name' => 'x.exe', 'host' => 'h']],
        ['type' => 'observation', 'id' => 'u', 'data' => ['kind' => 'user_account', 'account_type' => 'unix', 'login' => 'root']],
        Bundles::host('h', 'ws-07'),
    ]);
    Bundles::push($s->analyst, $bundle)->assertCreated();
    $c = Observation::query()->where('kind', 'process')->where('details->process_guid', 'c')->firstOrFail();
    expect($c->facts()['parent'])->toBe(Observation::query()->where('details->process_guid', 'b')->value('code'))
        ->and($c->facts())->toHaveKeys(['image', 'user']);
    Bundles::push($s->analyst, $bundle)->assertOk();

    $cycle = Bundles::make([
        $proc('x', ['process_guid' => 'x', 'parent' => 'y']),
        $proc('y', ['process_guid' => 'y', 'parent' => 'x']),
        Bundles::host('h', 'ws-09'),
    ], 'cycle');
    Bundles::push($s->analyst, $cycle)->assertUnprocessable();
    expect(Observation::query()->where('details->process_guid', 'x')->exists())->toBeFalse();
});
