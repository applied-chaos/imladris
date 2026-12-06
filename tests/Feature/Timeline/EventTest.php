<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const EVENTS = TimelineScene::BASE.'/events';

it('records an Event with the time as written, links and Citations, and flags it when it cites nothing', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    $user = $s->record('user_account', ['account_type' => 'windows-domain', 'login' => 'CORP\\svc_backup']);

    $s->analyst->post(EVENTS, [
        'title' => 'svc_backup logged on', 'description' => 'svc_backup logged on', 'kind' => 'authentication', 'time' => '2026-11-28T04:25:48+02:00', 'end_time' => '2026-11-28T02:40:00Z',
        'precision' => 'minute', 'original_timestamp' => '28/11/2026 04:25:48', 'source_zone' => '+02:00', 'observations' => [$host, $user],
        'citations' => [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => '4624']],
    ])->assertCreated()
        ->assertJsonPath('code', 'EVT-001')->assertJsonPath('kind', 'authentication')->assertJsonPath('time', '2026-11-28T02:25:48Z')->assertJsonPath('end_time', '2026-11-28T02:40:00Z')
        ->assertJsonPath('recorded_time', '2026-11-28T02:25:48Z')->assertJsonPath('precision', 'minute')->assertJsonPath('original_timestamp', '28/11/2026 04:25:48')
        ->assertJsonPath('source_zone', '+02:00')->assertJsonPath('author', 'analyst')->assertJsonPath('author_kind', 'human')->assertJsonPath('review_state', 'accepted')
        ->assertJsonPath('hosts.0.code', $host)->assertJsonPath('user_accounts.0.code', $user)->assertJsonPath('skew', null)->assertJsonPath('version', 1)
        ->assertJsonPath('citation_count', 1)->assertJsonPath('uncited', false)->assertJsonPath('citations.0.evidence', 'EV-001')->assertJsonPath('citations.0.locator', 'line 4');

    $s->analyst->post(EVENTS, ['title' => 'Bare', 'description' => 'Bare', 'time' => '2026-11-28T03:00:00Z'])->assertCreated()
        ->assertJsonPath('code', 'EVT-002')->assertJsonPath('uncited', true)->assertJsonPath('citation_count', 0);
    $s->viewer->get(EVENTS.'/EVT-001')->assertOk()->assertJsonPath('description', 'svc_backup logged on');
});

it('starts an Agent Event proposed', function (): void {
    $s = ObservationScene::make();

    $s->agent->post(EVENTS, ['title' => 'Beacon', 'description' => 'Beacon', 'time' => '2026-11-28T02:25:48Z'])->assertCreated()
        ->assertJsonPath('review_state', 'proposed')->assertJsonPath('author', 'agent:triage-bot')->assertJsonPath('author_kind', 'agent');
});

it('refuses times without a timezone, a range that ends first, unknown links and bad enums, and rolls back on a bad Citation', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001', EvidenceStatus::Pending);
    $host = $s->record('host', ['name' => 'fs-01']);
    $base = ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z'];

    foreach ([
        ['time' => '2026-11-28T02:25:48'], ['time' => 'yesterday'], ['title' => ''], ['title' => str_repeat('x', 201)], ['title' => "two\nlines"], ['description' => str_repeat('x', 20001)], ['end_time' => '2026-11-28T02:00:00Z'],
        ['kind' => 'dance'], ['precision' => 'year'], ['source_zone' => 'Mars/Base'], ['observations' => ['HO-099']], ['observations' => ['nope']],
        ['threat_actors' => [$host]], ['citations' => [['evidence' => 'EV-001']]], ['citations' => [['evidence' => 'EV-009']]],
    ] as $change) {
        $s->analyst->post(EVENTS, [...$base, ...$change])->assertUnprocessable();
    }
    expect(DB::table('events')->count())->toBe(0);
    $s->analyst->post(EVENTS, [...$base, 'source_zone' => 'Europe/London'])->assertCreated()->assertJsonPath('code', 'EVT-001');
});

it('links Threat Actors and filters the list apart from plain Observations on edit', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $actor = $s->record('threat_actor', ['name' => 'APT-X']);
    $code = TimelineScene::event($s, ['observations' => [$host], 'threat_actors' => [$actor]]);

    $s->analyst->patch(EVENTS."/{$code}", ['version' => 1, 'observations' => []])->assertOk()
        ->assertJsonPath('hosts', [])->assertJsonPath('threat_actors', [$actor])->assertJsonPath('version', 2);
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 2, 'threat_actors' => []])->assertOk()->assertJsonPath('threat_actors', [])->assertJsonPath('version', 3);
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 3, 'observations' => [$host, $actor]])->assertOk()->assertJsonCount(2, 'observations');
});

it('edits an Event by version and answers a stale version with the current one', function (): void {
    $s = ObservationScene::make();
    $code = TimelineScene::event($s, ['end_time' => '2026-11-28T03:00:00Z']);

    $s->analyst->patch(EVENTS."/{$code}", ['description' => 'No version'])->assertUnprocessable();
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 1, 'description' => 'Better', 'end_time' => null, 'kind' => 'file', 'time' => '2026-11-28T02:30:00Z'])->assertOk()
        ->assertJsonPath('description', 'Better')->assertJsonPath('end_time', null)->assertJsonPath('kind', 'file')->assertJsonPath('time', '2026-11-28T02:30:00Z')->assertJsonPath('version', 2);
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 2, 'title' => null])->assertUnprocessable();
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 2, 'end_time' => '2026-11-28T01:00:00Z'])->assertUnprocessable();
    $s->lead->patch(EVENTS."/{$code}", ['version' => 1, 'description' => 'Stale'])->assertConflict()
        ->assertJsonPath('current.description', 'Better')->assertJsonPath('current.version', 2)->assertJsonStructure(['message', 'current' => ['code']]);
});

it('removes an Event with its links and Citations, refusing a stale version or one a Finding cites', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    $code = TimelineScene::event($s, ['observations' => [$host], 'citations' => [['evidence' => 'EV-001']]]);
    $findings = TimelineScene::BASE.'/findings';
    $s->analyst->post($findings, ['statement' => 'Logon seen', 'citations' => [['target' => $code]]])->assertCreated();

    $s->analyst->delete(EVENTS."/{$code}")->assertUnprocessable();
    $s->analyst->delete(EVENTS."/{$code}?version=2")->assertConflict()->assertJsonPath('current.code', $code);
    $s->analyst->delete(EVENTS."/{$code}?version=1")->assertConflict();
    expect(DB::table('events')->whereNull('deleted_at')->count())->toBe(1);

    $citation = Json::string($s->analyst->get($findings.'/FD-001'), 'citations.0.id');
    $s->analyst->delete("{$findings}/FD-001/citations/{$citation}?version=1")->assertNoContent();
    $s->analyst->delete(EVENTS."/{$code}?version=1")->assertNoContent();
    $s->analyst->get(EVENTS."/{$code}")->assertNotFound();
    expect(DB::table('event_links')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('citations')->where('claim_type', 'event')->whereNull('deleted_at')->count())->toBe(0);
    $s->analyst->post(EVENTS, ['title' => 'again', 'description' => 'again', 'time' => '2026-11-28T02:25:48Z'])->assertCreated()->assertJsonPath('code', 'EVT-002');
});

it('cites and uncites Evidence for an Event with a version', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002', EvidenceStatus::Failed);
    $code = TimelineScene::event($s);

    $id = Json::string($s->analyst->post(EVENTS."/{$code}/citations", ['evidence' => 'EV-001', 'stance' => 'refutes', 'locator' => 'row 2', 'excerpt' => 'nope'])->assertCreated()
        ->assertJsonPath('evidence', 'EV-001')->assertJsonPath('stance', 'refutes')->assertJsonPath('version', 1), 'id');
    $s->analyst->post(EVENTS."/{$code}/citations", ['evidence' => 'EV-002'])->assertUnprocessable();
    $s->viewer->get(EVENTS."/{$code}")->assertJsonPath('citation_count', 1)->assertJsonPath('uncited', false);

    $s->analyst->delete(EVENTS."/{$code}/citations/{$id}")->assertUnprocessable();
    $s->analyst->delete(EVENTS."/{$code}/citations/{$id}?version=5")->assertConflict()->assertJsonPath('current.id', $id);
    $s->analyst->delete(EVENTS."/{$code}/citations/{$id}?version=1")->assertNoContent();
    $s->viewer->get(EVENTS."/{$code}")->assertJsonPath('uncited', true);
});

it('shows Restricted Evidence cited by an Event to members not named by code only', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $code = TimelineScene::event($s, ['citations' => [['evidence' => 'EV-001', 'locator' => 'row 9', 'excerpt' => 'secret']]]);
    $s->lead->put(TimelineScene::BASE.'/evidence/EV-001/restriction', ['named_members' => ['analyst']])->assertOk();

    $s->viewer->get(EVENTS."/{$code}")->assertOk()->assertJsonPath('citations.0.evidence', 'EV-001')->assertJsonPath('citations.0.restricted', true)
        ->assertJsonPath('citations.0.locator', '')->assertJsonPath('citations.0.excerpt', '');
    $s->analyst->get(EVENTS."/{$code}")->assertJsonPath('citations.0.excerpt', 'secret');
});

it('lets Viewers read, Analysts and Agents write, and hides the Incident from outsiders', function (): void {
    $s = ObservationScene::make();
    $code = TimelineScene::event($s);

    $s->viewer->get(EVENTS."/{$code}")->assertOk();
    $s->viewer->post(EVENTS, ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z'])->assertForbidden();
    $s->viewer->patch(EVENTS."/{$code}", ['version' => 1, 'description' => 'y'])->assertForbidden();
    $s->viewer->delete(EVENTS."/{$code}?version=1")->assertForbidden();
    $s->viewer->post(EVENTS."/{$code}/citations", ['evidence' => 'EV-001'])->assertForbidden();
    $s->outsider->get(EVENTS."/{$code}")->assertNotFound();
    $s->outsider->post(EVENTS, ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z'])->assertNotFound();
    $s->agent->post(EVENTS, ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z'])->assertCreated();
    $s->analyst->get(EVENTS.'/EVT-099')->assertNotFound();
});

it('lets a Finding cite an Event and follows the chain to the Evidence the Event cites', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $backed = TimelineScene::event($s, ['citations' => [['evidence' => 'EV-001']]]);
    $bare = TimelineScene::event($s);
    $findings = TimelineScene::BASE.'/findings';

    $s->analyst->post($findings, ['statement' => 'Logon seen', 'citations' => [['target' => $backed]]])->assertCreated()
        ->assertJsonPath('supported', true)->assertJsonPath('citations.0.kind', 'event')->assertJsonPath('citations.0.note', 'cites EV-001')
        ->assertJsonPath('citations.0.label', 'Logon');
    $s->analyst->post($findings, ['statement' => 'Hearsay', 'citations' => [['target' => $bare]]])->assertCreated()
        ->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'no_evidence');
    $s->analyst->post($findings, ['statement' => 'x', 'citations' => [['target' => 'EVT-099']]])->assertUnprocessable();
    $s->viewer->get(EVENTS."/{$backed}")->assertJsonPath('cited_by', ['FD-001']);
});

it('lists an Event history with links, Citations and edits, newest first, for a Viewer', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    $code = TimelineScene::event($s, ['observations' => [$host], 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 9']]]);
    $s->analyst->patch(EVENTS."/{$code}", ['version' => 1, 'description' => 'Edited'])->assertOk();

    $entries = Json::rows($s->viewer->get(EVENTS."/{$code}/history")->assertOk()->assertJsonPath('total', 4), 'entries');
    expect(array_column($entries, 'subject'))->toBe(['Event '.$code, 'Citation EV-001', 'Link', 'Event '.$code]);
    expect($entries[0]['action'])->toBe('edited');
    expect(json_encode($entries[2]))->toContain($host);
    $s->outsider->get(EVENTS."/{$code}/history")->assertNotFound();
    $s->analyst->get(EVENTS.'/EVT-099/history')->assertNotFound();
});

it('masks locator and excerpt of Restricted Evidence in an Event history', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $code = TimelineScene::event($s, ['citations' => [['evidence' => 'EV-001', 'locator' => 'row 9', 'excerpt' => 'secret']]]);
    $s->lead->put(TimelineScene::BASE.'/evidence/EV-001/restriction', ['named_members' => ['analyst']])->assertOk();

    $hidden = (string) $s->viewer->get(EVENTS."/{$code}/history")->assertOk()->getContent();
    expect($hidden)->toContain('EV-001');
    expect($hidden)->not->toContain('secret');
    expect($hidden)->not->toContain('row 9');
    expect((string) $s->analyst->get(EVENTS."/{$code}/history")->getContent())->toContain('secret');
});
