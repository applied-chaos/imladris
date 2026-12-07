<?php

declare(strict_types=1);

use App\Jobs\GenerateBundleExport;
use App\Jobs\GenerateReportExport;
use App\Jobs\GenerateStixExport;
use App\Jobs\GenerateTimelineExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\NvdFiles;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\StixSchema;
use Tests\Support\TimelineScene;

const AB_EVENTS = TimelineScene::BASE.'/events';

/**
 * An IP Address (IP-001) reaching two Hosts (HO-001, HO-002), as an accepted attacker Event citing EV-001, and a
 * responder Event with no basis.
 *
 * @return array{0: ObservationScene}
 */
function actorBasisScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'app-01']);
    $s->record('host', ['name' => 'app-02']);
    $s->record('ip_address', ['address' => '203.0.113.77']);
    TimelineScene::event($s, [
        'title' => 'Login from 203.0.113.77', 'time' => '2026-11-28T02:00:00Z', 'actor_side' => 'attacker', 'basis' => 'measured', 'confidence' => 80,
        'sources' => ['IP-001'], 'targets' => ['HO-001'], 'observations' => ['HO-002'], 'citations' => [['evidence' => 'EV-001']],
    ]);
    TimelineScene::event($s, ['title' => 'Isolated app-01', 'time' => '2026-11-28T03:00:00Z', 'actor_side' => 'responder', 'targets' => ['HO-001']]);
    TimelineScene::event($s, ['title' => 'Unclear', 'time' => '2026-11-28T04:00:00Z', 'basis' => 'measured'], $s->agent);

    return [$s];
}

/**
 * @return list<string> Event codes on the Timeline for the query
 */
function abCodes(ObservationScene $s, string $query): array
{
    return Json::column($s->viewer->get(TimelineScene::BASE.'/timeline?'.$query)->assertOk(), 'code', 'events');
}

it('records Actor side, Basis, Confidence and source and target links, and shows them', function (): void {
    [$s] = actorBasisScene();

    $event = $s->viewer->get(AB_EVENTS.'/EVT-001')->assertOk()
        ->assertJsonPath('actor_side', 'attacker')->assertJsonPath('basis', 'measured')->assertJsonPath('confidence', 80)
        ->assertJsonPath('sources.0.code', 'IP-001')->assertJsonPath('targets.0.code', 'HO-001')->assertJsonCount(1, 'sources')->assertJsonCount(1, 'targets');
    expect(array_column(Json::rows($event, 'observations'), 'code'))->toEqualCanonicalizing(['IP-001', 'HO-001', 'HO-002'])
        ->and(array_column(Json::rows($event, 'hosts'), 'code'))->toEqualCanonicalizing(['HO-001', 'HO-002']);
    expect(DB::table('event_links')->orderBy('role')->pluck('role')->all())->toBe(['involved', 'source', 'target', 'target']);
    $s->viewer->get(AB_EVENTS.'/EVT-002')->assertJsonPath('basis', null)->assertJsonPath('confidence', null)->assertJsonPath('sources', []);
});

it('refuses bad values and an Observation in two roles, storing nothing', function (): void {
    [$s] = actorBasisScene();
    $base = ['title' => 'x', 'time' => '2026-11-28T02:25:48Z'];

    foreach ([['actor_side' => 'villain'], ['basis' => 'guessed'], ['confidence' => 101], ['confidence' => -1], ['sources' => ['nope']], ['targets' => ['HO-099']],
        ['sources' => ['HO-001'], 'targets' => ['HO-001']], ['sources' => ['HO-001'], 'observations' => ['HO-001']]] as $change) {
        $s->analyst->post(AB_EVENTS, [...$base, ...$change])->assertUnprocessable();
    }
    expect(DB::table('events')->count())->toBe(3);
});

it('changes the fields as an audited edit, clears Confidence with null and moves a link between roles', function (): void {
    [$s] = actorBasisScene();

    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 1, 'actor_side' => 'other', 'basis' => 'inferred', 'confidence' => null])->assertOk()
        ->assertJsonPath('actor_side', 'other')->assertJsonPath('basis', 'inferred')->assertJsonPath('confidence', null)->assertJsonPath('version', 2);
    $id = DB::table('events')->where('code', 'EVT-001')->value('id');
    $after = Parsed::lastAudit('events', is_string($id) ? $id : '');
    expect($after['basis'])->toBe('inferred')->and($after['confidence'])->toBeNull();

    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 2, 'sources' => ['HO-002']])->assertOk()
        ->assertJsonPath('sources.0.code', 'HO-002')->assertJsonCount(1, 'sources')->assertJsonPath('targets.0.code', 'HO-001')->assertJsonPath('version', 3);
    $codes = array_column(Json::rows($s->viewer->get(AB_EVENTS.'/EVT-001'), 'observations'), 'code');
    expect($codes)->toEqualCanonicalizing(['HO-001', 'HO-002']);

    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 3, 'observations' => ['IP-001']])->assertOk()
        ->assertJsonPath('sources.0.code', 'HO-002')->assertJsonPath('targets.0.code', 'HO-001');
    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 4, 'targets' => [], 'sources' => ['HO-001']])->assertOk()
        ->assertJsonPath('targets', [])->assertJsonPath('sources.0.code', 'HO-001')->assertJsonCount(1, 'sources');
    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 5, 'targets' => ['HO-001'], 'sources' => ['HO-001']])->assertUnprocessable();
});

it('filters the Timeline by actor, basis, confidence, source, target and facts, with host matching any role', function (): void {
    [$s] = actorBasisScene();
    $q = static fn (string $filter): array => abCodes($s, 'filter='.rawurlencode($filter));

    expect($q('actor:attacker'))->toBe(['EVT-001'])
        ->and($q('actor:responder,attacker'))->toBe(['EVT-001', 'EVT-002'])
        ->and($q('actor:unknown'))->toBe(['EVT-003'])
        ->and($q('-actor:attacker'))->toBe(['EVT-002', 'EVT-003'])
        ->and($q('basis:measured'))->toBe(['EVT-001', 'EVT-003'])
        ->and($q('basis:none'))->toBe(['EVT-002'])
        ->and($q('confidence:>=50'))->toBe(['EVT-001'])
        ->and($q('confidence:10..70'))->toBe([])
        ->and($q('source:IP-001'))->toBe(['EVT-001'])
        ->and($q('target:HO-001'))->toBe(['EVT-001', 'EVT-002'])
        ->and($q('source:HO-001'))->toBe([])
        ->and($q('facts:yes'))->toBe(['EVT-001'])
        ->and($q('facts:no'))->toBe(['EVT-002', 'EVT-003'])
        ->and($q('host:HO-001'))->toBe(['EVT-001', 'EVT-002'])
        ->and(abCodes($s, 'actor_side=responder&actor_side=unknown'))->toBe(['EVT-002', 'EVT-003'])
        ->and(abCodes($s, 'basis[]=measured&facts=1'))->toBe(['EVT-001']);
    $s->viewer->get(TimelineScene::BASE.'/timeline?filter=actor:villain')->assertUnprocessable();
    $s->viewer->get(TimelineScene::BASE.'/timeline?basis=guessed')->assertUnprocessable();
});

it('counts every Actor side and Basis under the other filters', function (): void {
    [$s] = actorBasisScene();

    $timeline = $s->viewer->get(TimelineScene::BASE.'/timeline?actor_side=attacker')->assertOk();
    $actors = array_column(Json::rows($timeline, 'counts.actor_side'), 'count', 'value');
    $bases = array_column(Json::rows($timeline, 'counts.basis'), 'count', 'value');
    expect($actors)->toBe(['attacker' => 1, 'responder' => 1, 'other' => 0, 'unknown' => 1])
        ->and($bases)->toBe(['measured' => 1, 'inferred' => 0, 'assumed' => 0, 'owner-stated' => 0, 'unresolved' => 0, 'none' => 0]);
});

it('saves the new facets in a Timeline filter', function (): void {
    [$s] = actorBasisScene();

    $s->analyst->post(TimelineScene::BASE.'/filters', ['list' => 'timeline', 'name' => 'Facts', 'filters' => ['actor_side' => ['attacker'], 'basis' => ['measured'], 'facts' => true]])->assertCreated()
        ->assertJsonPath('filters.actor_side', ['attacker'])->assertJsonPath('filters.basis', ['measured'])->assertJsonPath('filters.facts', true);
});

it('imports the fields from a 2.2 bundle, refuses them in 2.1 and keeps a matched Event\'s own', function (): void {
    $s = ObservationScene::make();
    $event = ['type' => 'event', 'id' => 'e1', 'title' => 'Beacon', 'time' => '2026-12-04T10:00:00Z', 'actor_side' => 'attacker', 'basis' => 'measured', 'confidence' => 60, 'sources' => ['ip1'], 'targets' => ['h1']];
    $records = [Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9'), $event];

    expect(Bundles::problems(Bundles::push($s->analyst, Bundles::make($records, version: '2.1'))))
        ->toContain('record e1: actor_side: needs bundle_version 2.2')->toContain('record e1: sources: needs bundle_version 2.2')->toContain('record e1: confidence: needs bundle_version 2.2');

    Bundles::push($s->analyst, Bundles::make($records, version: '2.2'))->assertCreated();
    $s->viewer->get(AB_EVENTS.'/EVT-001')->assertJsonPath('actor_side', 'attacker')->assertJsonPath('basis', 'measured')->assertJsonPath('confidence', 60)
        ->assertJsonPath('sources.0.code', 'IP-001')->assertJsonPath('targets.0.code', 'HO-001');

    $changed = [...$event, 'actor_side' => 'responder', 'basis' => 'assumed'];
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9'), $changed], 'again', '2.2'))->assertCreated()->assertJsonPath('batch.matched', 3);
    $s->viewer->get(AB_EVENTS.'/EVT-001')->assertJsonPath('actor_side', 'attacker')->assertJsonPath('basis', 'measured');
});

it('writes the fields and link roles in a bundle export', function (): void {
    Storage::fake();
    Queue::fake();
    [$s] = actorBasisScene();

    $id = Json::string($s->lead->post(TimelineScene::BASE.'/bundle-exports')->assertStatus(202), 'id');
    app()->call([new GenerateBundleExport($id), 'handle']);
    $bundle = Parsed::decode((string) $s->lead->get(TimelineScene::BASE."/bundle-exports/{$id}/download")->assertOk()->getContent());
    $events = array_values(array_filter(Parsed::rows($bundle, 'records'), static fn (array $r): bool => $r['type'] === 'event'));
    expect($bundle['bundle_version'])->toBe('2.2')
        ->and($events[0])->toMatchArray(['actor_side' => 'attacker', 'basis' => 'measured', 'confidence' => 80, 'sources' => ['x:IP-001'], 'targets' => ['x:HO-001'], 'observations' => ['x:HO-002']])
        ->and($events[1])->not->toHaveKey('basis')->and($events[1])->not->toHaveKey('sources');
});

it('exports the columns in CSV and JSON', function (): void {
    Storage::fake();
    Queue::fake();
    [$s] = actorBasisScene();
    $run = static function (string $format, string ...$columns) use ($s): string {
        $id = Json::string($s->viewer->post(TimelineScene::BASE.'/timeline/exports', ['format' => $format, ...($columns === [] ? [] : ['columns' => $columns])])->assertStatus(202), 'id');
        app()->call([new GenerateTimelineExport($id), 'handle']);

        return (string) $s->viewer->get(TimelineScene::BASE."/timeline/exports/{$id}/download")->assertOk()->getContent();
    };

    $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', '\\'), explode("\r\n", trim($run('csv', 'event', 'actor_side', 'basis', 'confidence', 'source', 'target'))));
    expect($rows[0])->toBe(['Time', 'Event', 'Actor', 'Basis', 'Confidence', 'Source', 'Target'])
        ->and($rows[1])->toBe(['2026-11-28T02:00:00Z', 'EVT-001', 'attacker', 'measured', '80', 'IP-001 203.0.113.77', 'HO-001 app-01'])
        ->and($rows[2])->toBe(['2026-11-28T03:00:00Z', 'EVT-002', 'responder', '', '', '', 'HO-001 app-01']);

    $json = Parsed::decode($run('json'));
    expect(Parsed::rows($json, 'events')[0])->toMatchArray(['actor_side' => 'attacker', 'basis' => 'measured', 'confidence' => 80, 'sources' => ['IP-001'], 'targets' => ['HO-001']]);
});

it('carries the fields and link roles in the STIX Event', function (): void {
    Storage::fake();
    Queue::fake();
    [$s] = actorBasisScene();

    $id = Json::string($s->lead->post(TimelineScene::BASE.'/stix-exports', [])->assertStatus(202), 'id');
    app()->call([new GenerateStixExport($id), 'handle']);
    $raw = (string) $s->lead->get(TimelineScene::BASE."/stix-exports/{$id}/download")->assertOk()->getContent();
    $objects = Parsed::rows(Parsed::decode($raw), 'objects');
    $ids = array_column($objects, 'id', 'value');
    $event = array_values(array_filter($objects, static fn (array $o): bool => $o['type'] === 'x-imladris-event' && $o['name'] === 'Login from 203.0.113.77'))[0];

    expect($event)->toMatchArray(['actor_side' => 'attacker', 'basis' => 'measured', 'confidence' => 80])
        ->and($event['x_imladris_source_refs'])->toBe([$ids['203.0.113.77']])
        ->and($event['x_imladris_target_refs'])->toHaveCount(1)
        ->and($event['observable_refs'])->toContain($ids['203.0.113.77'])
        ->and(StixSchema::violations($raw))->toBe([]);
});

it('prints actor and basis beside an Event in the Report, and reads an older stored Report as before', function (): void {
    Storage::fake();
    Queue::fake();
    [$s] = actorBasisScene();

    $s->analyst->post(TimelineScene::BASE.'/reports')->assertCreated()->assertJsonPath('content.timeline.0.actor_side', 'attacker')->assertJsonPath('content.timeline.0.basis', 'measured');
    $s->lead->post(TimelineScene::BASE.'/reports/RP-001/approve', ['version' => 1])->assertOk();
    foreach (['markdown', 'pdf'] as $format) {
        $id = Json::string($s->lead->post(TimelineScene::BASE.'/reports/RP-001/exports', ['format' => $format])->assertStatus(202), 'id');
        app()->call([new GenerateReportExport($id), 'handle']);
        $body = (string) $s->lead->get(TimelineScene::BASE."/reports/RP-001/exports/{$id}/download")->assertOk()->getContent();
        $format === 'markdown' && expect($body)->toContain('Login from 203.0.113.77')->toContain('(actor attacker, basis measured)');
    }

    $content = DB::table('incident_reports')->value('content');
    $stored = Parsed::decode(is_string($content) ? $content : '');
    $stored['timeline'] = array_map(static fn (array $row): array => array_diff_key($row, ['actor_side' => 1, 'basis' => 1]), Parsed::rows($stored, 'timeline'));
    DB::table('incident_reports')->update(['content' => json_encode($stored)]);
    $s->viewer->get(TimelineScene::BASE.'/reports/RP-001')->assertOk()->assertJsonPath('content.timeline.0.actor_side', null);
});

it('keeps a link\'s role through a Host Merge and its reverse', function (): void {
    [$s] = actorBasisScene();
    $s->record('host', ['name' => 'app-01.corp']);
    $s->analyst->patch(AB_EVENTS.'/EVT-002', ['version' => 1, 'targets' => ['HO-003']])->assertOk();

    $merge = Json::string($s->analyst->post(TimelineScene::BASE.'/observations/HO-003/merge', [...ObservationScene::mergeVersions('HO-003', 'HO-002'), 'into' => 'HO-002', 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'id');
    $s->viewer->get(AB_EVENTS.'/EVT-002')->assertJsonPath('targets.0.code', 'HO-002');
    $s->analyst->post(TimelineScene::BASE."/merges/{$merge}/reverse")->assertOk();
    $s->viewer->get(AB_EVENTS.'/EVT-002')->assertJsonPath('targets.0.code', 'HO-003');
});

it('moves basis and actor-unconfirmed Tags into empty fields as edits by the named person, once', function (): void {
    [$s] = actorBasisScene();
    $tag = static fn (string $code, string $name) => $s->analyst->post(AB_EVENTS."/{$code}/tags", ['name' => $name])->assertOk();
    $tag('EVT-002', 'basis:owner-stated');
    $tag('EVT-002', 'actor-unconfirmed');
    $tag('EVT-001', 'basis:assumed');
    $tag('EVT-003', 'actor-unconfirmed');

    NvdFiles::artisan('events:fields-from-tags', ['incident' => 'INC-0001', '--as' => 'viewer'])->assertFailed();
    NvdFiles::artisan('events:fields-from-tags', ['incident' => 'INC-0001', '--as' => 'triage-bot'])->assertFailed();
    NvdFiles::artisan('events:fields-from-tags', ['incident' => 'INC-0001', '--as' => 'analyst'])->assertSuccessful()
        ->expectsOutputToContain('Set Basis on 1 Events and Actor side on 1');

    $s->viewer->get(AB_EVENTS.'/EVT-002')->assertJsonPath('basis', 'owner-stated')->assertJsonPath('actor_side', 'responder')->assertJsonPath('version', 2)
        ->assertJsonPath('tags.0.name', 'actor-unconfirmed');
    $s->viewer->get(AB_EVENTS.'/EVT-001')->assertJsonPath('basis', 'measured')->assertJsonPath('version', 1);
    $s->viewer->get(AB_EVENTS.'/EVT-003')->assertJsonPath('actor_side', 'unknown');
    $audit = DB::table('audit_log')->where('entity_type', 'events')->where('action', 'updated')->orderByDesc('sequence')->first();
    expect(DB::table('principals')->where('id', $audit?->author_id)->value('username'))->toBe('analyst');

    NvdFiles::artisan('events:fields-from-tags', ['incident' => 'INC-0001', '--as' => 'analyst'])->assertSuccessful()
        ->expectsOutputToContain('Set Basis on 0 Events and Actor side on 0');
});

it('gives a status Event none of the fields', function (): void {
    $s = ObservationScene::make();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'contained', 'version' => Json::int($s->lead->get('/api/incidents/INC-0001')->assertOk(), 'version')])->assertOk();

    $s->viewer->get(AB_EVENTS.'/EVT-001')->assertJsonPath('actor_side', null)->assertJsonPath('basis', null)->assertJsonPath('confidence', null);
    $s->analyst->patch(AB_EVENTS.'/EVT-001', ['version' => 1, 'basis' => 'measured'])->assertConflict();
});
