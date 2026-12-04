<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use App\Timeline\ClockSkew;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const SKEW = TimelineScene::BASE.'/hosts/HO-001/clock-skew';

/** @return array{0: ObservationScene, 1: string} a scene with Host HO-001, EV-001 and an Event on it at 02:25:48Z */
function skewedHost(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);

    return [$s, TimelineScene::event($s, ['observations' => [$host]])];
}

it('records a Host Clock Skew backed by Evidence and shifts that Host\'s Events', function (): void {
    [$s, $event] = skewedHost();

    $s->analyst->put(SKEW, ['offset_seconds' => 192, 'note' => 'NTP off', 'citations' => [['evidence' => 'EV-001', 'locator' => 'w32tm']]])->assertOk()
        ->assertJsonPath('code', 'CS-001')->assertJsonPath('offset_seconds', 192)->assertJsonPath('label', '+3m12s')->assertJsonPath('note', 'NTP off')
        ->assertJsonPath('host.code', 'HO-001')->assertJsonPath('evidence', ['EV-001'])->assertJsonPath('review_state', 'accepted')->assertJsonPath('recorded_by', 'analyst')->assertJsonPath('version', 1);

    $s->viewer->get(SKEW)->assertOk()->assertJsonPath('label', '+3m12s');
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:29:00Z')->assertJsonPath('recorded_time', '2026-11-28T02:25:48Z')
        ->assertJsonPath('skew.offset_seconds', 192)->assertJsonPath('skew.host.code', 'HO-001');
    $s->viewer->get(TimelineScene::BASE.'/clock-skews')->assertOk()->assertJsonCount(1)->assertJsonPath('0.host.name', 'fs-01');
});

it('labels offsets', function (): void {
    expect(array_map(ClockSkew::labelFor(...), [192, -3600, 45, 0, 3661, -90]))->toBe(['+3m12s', '-1h', '+45s', '+0s', '+1h1m1s', '-1m30s']);
});

it('needs a Host, at least one Citation of registered Evidence, and an offset within a week', function (): void {
    [$s] = skewedHost();
    ObservationScene::evidence('EV-002', EvidenceStatus::Pending);
    $s->record('ip_address', ['address' => '10.0.0.5']);

    $s->analyst->put(SKEW, ['offset_seconds' => 5])->assertUnprocessable()->assertJsonValidationErrors('citations');
    $s->analyst->put(SKEW, ['offset_seconds' => 5, 'citations' => []])->assertUnprocessable();
    $s->analyst->put(SKEW, ['offset_seconds' => 5, 'citations' => [['evidence' => 'EV-002']]])->assertUnprocessable()->assertJsonValidationErrors('citations.0.evidence');
    $s->analyst->put(SKEW, ['offset_seconds' => 604801, 'citations' => [['evidence' => 'EV-001']]])->assertUnprocessable();
    $s->analyst->put(SKEW, ['citations' => [['evidence' => 'EV-001']]])->assertUnprocessable();
    $s->analyst->put(TimelineScene::BASE.'/hosts/HO-002/clock-skew', ['offset_seconds' => 5, 'citations' => [['evidence' => 'EV-001']]])->assertNotFound();
    $s->analyst->put(TimelineScene::BASE.'/hosts/HO-009/clock-skew', ['offset_seconds' => 5, 'citations' => [['evidence' => 'EV-001']]])->assertNotFound();
    $s->viewer->get(SKEW)->assertNotFound();
    expect(DB::table('clock_skews')->count())->toBe(0);
});

it('replaces a Host\'s earlier Clock Skew, keeping the old one in the history', function (): void {
    [$s, $event] = skewedHost();
    TimelineScene::skew($s, 'HO-001', 60)->assertOk()->assertJsonPath('code', 'CS-001');

    TimelineScene::skew($s, 'HO-001', -30)->assertOk()->assertJsonPath('code', 'CS-002')->assertJsonPath('label', '-30s');
    $s->viewer->get(TimelineScene::BASE.'/clock-skews')->assertJsonCount(1);
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:25:18Z');
    expect(DB::table('clock_skews')->whereNull('deleted_at')->count())->toBe(1)->and(DB::table('clock_skews')->count())->toBe(2)
        ->and(DB::table('audit_log')->where('entity_type', 'clock_skews')->where('action', 'deleted')->count())->toBe(1);
});

it('applies only an accepted Clock Skew, so an Agent\'s proposed one shifts nothing until a person replaces it', function (): void {
    [$s, $event] = skewedHost();

    TimelineScene::skew($s, 'HO-001', 120, as: $s->agent)->assertOk()->assertJsonPath('review_state', 'proposed')->assertJsonPath('recorded_by', 'agent:triage-bot');
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:25:48Z')->assertJsonPath('skew', null);
    $s->viewer->get(TimelineScene::BASE.'/clock-skews')->assertJsonPath('0.review_state', 'proposed');

    TimelineScene::skew($s, 'HO-001', 120)->assertOk()->assertJsonPath('review_state', 'accepted');
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:27:48Z');
    TimelineScene::skew($s, 'HO-001', 999, as: $s->agent)->assertConflict();
    $s->viewer->get(SKEW)->assertJsonPath('offset_seconds', 120);
});

it('applies the Clock Skew of the lowest-coded linked Host and names the others', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'a']);
    $s->record('host', ['name' => 'b']);
    TimelineScene::skew($s, 'HO-001', 100)->assertOk();
    $s->analyst->put(TimelineScene::BASE.'/hosts/HO-002/clock-skew', ['offset_seconds' => 500, 'citations' => [['evidence' => 'EV-001']]])->assertOk();
    $event = TimelineScene::event($s, ['observations' => ['HO-002', 'HO-001']]);

    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:27:28Z')->assertJsonPath('skew.host.code', 'HO-001')
        ->assertJsonPath('other_skew_hosts', ['HO-002']);
});

it('shifts both ends of a range', function (): void {
    [$s] = skewedHost();
    $event = TimelineScene::event($s, ['observations' => ['HO-001'], 'end_time' => '2026-11-28T03:00:00Z']);
    TimelineScene::skew($s, 'HO-001', 3600)->assertOk();

    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T03:25:48Z')->assertJsonPath('end_time', '2026-11-28T04:00:00Z');
});

it('clears a Clock Skew by version, restoring the recorded times', function (): void {
    [$s, $event] = skewedHost();
    TimelineScene::skew($s, 'HO-001', 60)->assertOk();

    $s->analyst->delete(SKEW)->assertUnprocessable();
    $s->analyst->delete(SKEW.'?version=3')->assertConflict()->assertJsonPath('current.code', 'CS-001')->assertJsonPath('current.version', 1);
    $s->analyst->delete(SKEW.'?version=1')->assertNoContent();
    $s->viewer->get(SKEW)->assertNotFound();
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('time', '2026-11-28T02:25:48Z');
    expect(DB::table('citations')->where('claim_type', 'clock_skew')->whereNull('deleted_at')->count())->toBe(0);
});

it('lets Viewers read, Analysts and Agents write, and hides the Incident from outsiders', function (): void {
    [$s] = skewedHost();
    TimelineScene::skew($s, 'HO-001', 60)->assertOk();

    $s->viewer->get(SKEW)->assertOk();
    TimelineScene::skew($s, 'HO-001', 5, as: $s->viewer)->assertForbidden();
    $s->viewer->delete(SKEW.'?version=1')->assertForbidden();
    $s->outsider->get(SKEW)->assertNotFound();
    $s->outsider->get(TimelineScene::BASE.'/clock-skews')->assertNotFound();
});

it('moves a Clock Skew and Event links to the survivor of a Host Merge and back on reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-01.corp']);
    $event = TimelineScene::event($s, ['observations' => [$b]]);
    TimelineScene::skew($s, $b, 90)->assertOk();

    $merge = Json::string($s->analyst->post(TimelineScene::BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'id');
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('hosts.0.code', $a)->assertJsonPath('time', '2026-11-28T02:27:18Z');
    $s->viewer->get(TimelineScene::BASE."/hosts/{$a}/clock-skew")->assertOk()->assertJsonPath('offset_seconds', 90);

    $s->analyst->post(TimelineScene::BASE."/merges/{$merge}/reverse")->assertOk();
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonPath('hosts.0.code', $b);
    $s->viewer->get(TimelineScene::BASE."/hosts/{$b}/clock-skew")->assertOk();
    $s->viewer->get(TimelineScene::BASE."/hosts/{$a}/clock-skew")->assertNotFound();
});

it('keeps the survivor\'s Clock Skew when both Hosts have one, and drops a duplicate Event link', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-01.corp']);
    $event = TimelineScene::event($s, ['observations' => [$a, $b]]);
    TimelineScene::skew($s, $a, 10)->assertOk();
    TimelineScene::skew($s, $b, 20)->assertOk();

    $merge = Json::string($s->analyst->post(TimelineScene::BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'id');
    $s->viewer->get(TimelineScene::BASE."/hosts/{$a}/clock-skew")->assertJsonPath('offset_seconds', 10);
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonCount(1, 'observations');

    $s->analyst->post(TimelineScene::BASE."/merges/{$merge}/reverse")->assertOk();
    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertJsonCount(2, 'observations');
});
