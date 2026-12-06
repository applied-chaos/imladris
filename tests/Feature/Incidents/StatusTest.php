<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const STATUS = '/api/incidents/INC-0001/status';

function incidentVersion(ObservationScene $s): int
{
    $version = $s->lead->get('/api/incidents/INC-0001')->json('version');
    assert(is_int($version));

    return $version;
}

/** @return TestResponse<Response> */
function changeStatus(ObservationScene $s, string $status, string $reason = '', ?int $version = null): TestResponse
{
    return $s->lead->post(STATUS, ['status' => $status, 'version' => $version ?? incidentVersion($s), 'reason' => $reason]);
}

it('lets a Lead move the Incident through its phases and records each change as an Event', function (): void {
    $s = ObservationScene::make();

    changeStatus($s, 'contained', 'Host isolated')->assertOk()->assertJsonPath('status', 'contained')->assertJsonPath('version', 2);
    changeStatus($s, 'eradicated')->assertOk()->assertJsonPath('status', 'eradicated');

    $events = Json::rows($s->viewer->get(TimelineScene::BASE.'/timeline'), 'events');
    expect(array_column($events, 'description'))->toBe([
        'Incident status changed from open to contained: Host isolated',
        'Incident status changed from contained to eradicated',
    ])->and(array_column($events, 'kind'))->toBe(['incident_status', 'incident_status'])
        ->and(array_column($events, 'author'))->toBe(['lead', 'lead'])
        ->and(array_column($events, 'review_state'))->toBe(['accepted', 'accepted']);
    $s->viewer->get('/api/incidents/INC-0001')->assertJsonPath('status', 'eradicated');
});

it('refuses a no-op, a stale version, an unknown status and anyone but a Lead who is a person', function (): void {
    $s = ObservationScene::make();
    $stale = incidentVersion($s);
    changeStatus($s, 'contained')->assertOk();

    changeStatus($s, 'contained')->assertUnprocessable()->assertJsonValidationErrors('status');
    changeStatus($s, 'recovered', version: $stale)->assertConflict()->assertJsonPath('current.status', 'contained');
    changeStatus($s, 'nonsense')->assertUnprocessable();
    $body = ['status' => 'recovered', 'version' => incidentVersion($s)];
    $s->analyst->post(STATUS, $body)->assertForbidden();
    $s->viewer->post(STATUS, $body)->assertForbidden();
    $s->agent->post(STATUS, $body)->assertForbidden();
    $s->outsider->post(STATUS, $body)->assertNotFound();
    $s->viewer->get('/api/incidents/INC-0001')->assertJsonPath('status', 'contained');
});

it('keeps a closed Incident read-only for everyone until a Lead reopens it', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();
    changeStatus($s, 'closed', 'Done')->assertOk();

    foreach ([$s->analyst, $s->lead, $s->agent] as $writer) {
        $writer->post(TimelineScene::BASE.'/observations', ['kind' => 'host', 'name' => 'fs-02'])->assertStatus(423);
    }
    $s->analyst->patch(TimelineScene::BASE.'/observations/HO-001', ['version' => 1, 'attributes' => []])->assertStatus(423);
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'x'])->assertStatus(423);
    $s->analyst->post(TimelineScene::BASE.'/events', ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z'])->assertStatus(423);
    $s->lead->patch('/api/incidents/INC-0001', ['version' => incidentVersion($s), 'title' => 'Renamed'])->assertStatus(423)
        ->assertJsonPath('message', 'INC-0001 is closed; a Lead must reopen it to change it.');
    $s->lead->post(TimelineScene::BASE.'/members', ['username' => 'outsider', 'role' => 'viewer'])->assertStatus(423);
    $s->outsider->post(TimelineScene::BASE.'/observations', ['kind' => 'host', 'name' => 'x'])->assertNotFound();

    $s->viewer->get(TimelineScene::BASE.'/observations')->assertOk();
    $s->viewer->get(TimelineScene::BASE.'/timeline')->assertOk();
    $s->viewer->get(TimelineScene::BASE.'/evidence/EV-001')->assertOk();
    expect(Api::rows($s->viewer->get(TimelineScene::BASE.'/observations')))->toHaveCount(1);

    $s->analyst->post(STATUS, ['status' => 'open', 'version' => incidentVersion($s)])->assertForbidden();
    changeStatus($s, 'open', 'New activity')->assertOk()->assertJsonPath('status', 'open');
    $s->analyst->post(TimelineScene::BASE.'/observations', ['kind' => 'host', 'name' => 'fs-02'])->assertCreated();
});

it('keeps status Events out of the uncited count, the review queue and any edit', function (): void {
    $s = ObservationScene::make();
    changeStatus($s, 'contained')->assertOk();

    $timeline = $s->viewer->get(TimelineScene::BASE.'/timeline')->assertOk();
    expect($timeline->json('matched'))->toBe(1)->and($timeline->json('uncited'))->toBe(0);
    $s->viewer->get(TimelineScene::BASE.'/review')->assertJsonPath('counts.event', 0);
    $s->viewer->get(TimelineScene::BASE.'/review/EVT-001')->assertNotFound();

    $s->lead->patch(TimelineScene::BASE.'/events/EVT-001', ['version' => 1, 'description' => 'Edited'])->assertConflict();
    $s->lead->delete(TimelineScene::BASE.'/events/EVT-001?version=1')->assertConflict();
    $s->lead->post(TimelineScene::BASE.'/events/EVT-001/citations', ['evidence' => 'EV-001'])->assertConflict();
    $s->lead->post(TimelineScene::BASE.'/events', ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z', 'kind' => 'incident_status'])
        ->assertUnprocessable()->assertJsonValidationErrors('kind');
});

it('does not let a Finding rest on a status Event: it is a decision, not Evidence', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    changeStatus($s, 'contained')->assertOk();

    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Contained', 'citations' => [['target' => 'EVT-001']]])
        ->assertUnprocessable()->assertJsonValidationErrors('citations.0.target');
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Contained', 'citations' => [['target' => 'EV-001']]])
        ->assertCreated()->assertJsonPath('supported', true);
});

it('audits the status change with the Event in one history', function (): void {
    $s = ObservationScene::make();
    changeStatus($s, 'recovered', 'Back to normal')->assertOk();

    $types = array_column(Api::rows($s->lead->get(TimelineScene::BASE.'/audit')), 'entity_type');
    expect($types)->toContain('incidents')->toContain('events');
});
