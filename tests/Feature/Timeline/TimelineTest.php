<?php

declare(strict_types=1);

use App\Records\ReviewState;
use App\Timeline\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const TIMELINE = TimelineScene::BASE.'/timeline';

/**
 * Two Hosts, a User Account and a Threat Actor with five Events, HO-001's clock running 10 minutes slow.
 *
 * @return array{0: ObservationScene, 1: array<string, string>} the scene and Event codes by name
 */
function busyIncident(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'dc-01']);
    $s->record('user_account', ['account_type' => 'windows-domain', 'login' => 'CORP\\svc_backup']);
    $s->record('threat_actor', ['name' => 'APT-X']);
    TimelineScene::skew($s, 'HO-001', 600)->assertOk();

    $codes = [
        'logon' => TimelineScene::event($s, ['description' => 'Logon at fs', 'time' => '2026-11-28T02:00:00Z', 'kind' => 'authentication', 'observations' => ['HO-001', 'UA-001'], 'citations' => [['evidence' => 'EV-001']]]),
        'dc' => TimelineScene::event($s, ['description' => 'Ticket on dc', 'time' => '2026-11-28T02:05:00Z', 'kind' => 'network', 'observations' => ['HO-002'], 'citations' => [['evidence' => 'EV-001']]]),
        'spray' => TimelineScene::event($s, ['description' => 'Spray start', 'time' => '2026-11-28T01:00:00Z', 'threat_actors' => ['TA-001']]),
        'agent' => TimelineScene::event($s, ['description' => 'Beacon seen', 'time' => '2026-11-28T03:00:00Z', 'kind' => 'execution'], $s->agent),
        'range' => TimelineScene::event($s, ['description' => 'Exfil window', 'time' => '2026-11-28T04:00:00Z', 'end_time' => '2026-11-28T05:00:00Z', 'observations' => ['HO-001'], 'citations' => [['evidence' => 'EV-001']]]),
    ];

    return [$s, $codes];
}

/**
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function timelineCodes(TestResponse $response): array
{
    return Json::column($response, 'code', 'events');
}

it('orders Events by their Clock Skew-applied time, with totals', function (): void {
    [$s, $c] = busyIncident();

    $t = $s->viewer->get(TIMELINE)->assertOk()->assertJsonPath('total', 5)->assertJsonPath('matched', 5)->assertJsonPath('uncited', 2);

    expect(timelineCodes($t))->toBe([$c['spray'], $c['dc'], $c['logon'], $c['agent'], $c['range']])
        ->and($t->json('events.2.time'))->toBe('2026-11-28T02:10:00Z')->and($t->json('events.2.recorded_time'))->toBe('2026-11-28T02:00:00Z')
        ->and($t->json('events.2.skew.label'))->toBe('+10m');
});

it('pages the matches in SQL, keeping matched the full count', function (): void {
    [$s, $c] = busyIncident();

    $t = $s->viewer->get(TIMELINE.'?limit=2&offset=1')->assertOk()->assertJsonPath('total', 5)->assertJsonPath('matched', 5);
    expect(timelineCodes($t))->toBe([$c['dc'], $c['logon']]);

    $t = $s->viewer->get(TIMELINE.'?filter='.rawurlencode('kind:network').'&limit=1&offset=1')->assertOk()->assertJsonPath('matched', 1);
    expect(timelineCodes($t))->toBe([]);

    foreach (['limit=0', 'limit=501', 'offset=-1'] as $query) {
        $s->viewer->get(TIMELINE.'?'.$query)->assertUnprocessable();
    }
});

it('has no write routes', function (): void {
    [$s] = busyIncident();

    $s->lead->post(TIMELINE)->assertStatus(405);
    $s->lead->put(TIMELINE)->assertStatus(405);
    $s->lead->patch(TIMELINE)->assertStatus(405);
    $s->lead->delete(TIMELINE)->assertStatus(405);
});

it('filters by Review State, Host, User Account, Observation, kind, text, Threat Actor, author and Citations', function (): void {
    [$s, $c] = busyIncident();
    $get = static fn (string $query): array => timelineCodes($s->viewer->get(TIMELINE.'?'.$query)->assertOk());

    expect($get('review_state=proposed'))->toBe([$c['agent']])
        ->and($get('review_state[]=proposed&review_state[]=accepted'))->toHaveCount(5)
        ->and($get('host=HO-001'))->toBe([$c['logon'], $c['range']])
        ->and($get('host=HO-001&host=HO-002'))->toBe([$c['dc'], $c['logon'], $c['range']])
        ->and($get('host[]=HO-002'))->toBe([$c['dc']])
        ->and($get('user_account=UA-001'))->toBe([$c['logon']])
        ->and($get('observation=TA-001'))->toBe([$c['spray']])
        ->and($get('kind=network'))->toBe([$c['dc']])
        ->and($get('text=ticket'))->toBe([$c['dc']])
        ->and($get('text='.$c['range']))->toBe([$c['range']])
        ->and($get('threat_actor=apt'))->toBe([$c['spray']])
        ->and($get('author=agent:triage-bot'))->toBe([$c['agent']])
        ->and($get('citations=without'))->toBe([$c['spray'], $c['agent']])
        ->and($get('citations=cites'))->toBe([$c['dc'], $c['logon'], $c['range']]);
});

it('filters by more than one kind, as kind=a&kind=b or kind[]=a', function (): void {
    [$s, $c] = busyIncident();
    $get = static fn (string $query): array => timelineCodes($s->viewer->get(TIMELINE.'?'.$query)->assertOk());

    expect($get('kind=authentication&kind=network'))->toBe([$c['dc'], $c['logon']])
        ->and($get('kind[]=authentication&kind[]=execution'))->toBe([$c['logon'], $c['agent']])
        ->and($get('kind%5B0%5D=authentication&kind%5B1%5D=execution'))->toBe([$c['logon'], $c['agent']]);
    $s->viewer->get(TIMELINE.'?kind[]=network&kind[]=dance')->assertUnprocessable();
});

it('counts what each option would match, leaving out the filter being edited', function (): void {
    [$s] = busyIncident();
    $counts = static function (string $query, string $facet) use ($s): array {
        $out = [];
        foreach (Json::rows($s->viewer->get(TIMELINE.'?'.$query)->assertOk(), "counts.{$facet}") as $row) {
            assert(is_string($row['value']) && is_int($row['count']));
            $out[$row['value']] = $row['count'];
        }

        return $out;
    };

    expect($counts('', 'kind'))->toBe(['authentication' => 1, 'execution' => 1, 'network' => 1, 'file' => 0, 'other' => 2, 'incident_status' => 0])
        ->and($counts('kind=network', 'kind'))->toBe(['authentication' => 1, 'execution' => 1, 'network' => 1, 'file' => 0, 'other' => 2, 'incident_status' => 0])
        ->and($counts('host=HO-001', 'kind')['authentication'])->toBe(1)
        ->and($counts('host=HO-001', 'kind')['network'])->toBe(0)
        ->and($counts('', 'review_state'))->toBe(['proposed' => 1, 'accepted' => 4, 'rejected' => 0])
        ->and($counts('kind=other', 'citations'))->toBe(['cites' => 1, 'without' => 1])
        ->and($counts('host=HO-002', 'host'))->toBe(['HO-001' => 2, 'HO-002' => 1])
        ->and($counts('', 'threat_actor'))->toBe(['TA-001' => 1])
        ->and($counts('kind=network', 'threat_actor'))->toBe([]);
});

it('filters by time after Clock Skew, keeping a range that overlaps the window', function (): void {
    [$s, $c] = busyIncident();
    $get = static fn (string $query): array => timelineCodes($s->viewer->get(TIMELINE.'?'.$query)->assertOk());

    expect($get('from=2026-11-28T02:08:00Z&to=2026-11-28T02:30:00Z'))->toBe([$c['logon']])
        ->and($get('from=2026-11-28T02:11:00Z&to=2026-11-28T03:30:00Z'))->toBe([$c['agent']])
        ->and($get('from=2026-11-28T04:30:00Z'))->toBe([$c['range']])
        ->and($get('to=2026-11-28T01:30:00Z'))->toBe([$c['spray']])
        ->and($get('from=2026-11-28T04%3A30%3A00%2B00%3A00'))->toBe([$c['range']]);
});

it('does not shift an Event for a proposed Clock Skew', function (): void {
    [$s, $c] = busyIncident();
    DB::table('clock_skews')->update(['review_state' => ReviewState::Proposed->value]);

    expect(timelineCodes($s->viewer->get(TIMELINE)))->toBe([$c['spray'], $c['logon'], $c['dc'], $c['agent'], $c['range']]);
});

it('shows Time first and the chosen columns in order, listing the ones available', function (): void {
    [$s] = busyIncident();

    $t = $s->viewer->get(TIMELINE.'?columns=author&columns=event&columns=time')->assertOk();
    expect(Json::column($t, 'key', 'columns'))->toBe(['time', 'author', 'event'])->and(Json::column($t, 'label', 'columns'))->toBe(['Time', 'Author', 'Event']);
    expect(Json::column($s->viewer->get(TIMELINE), 'key', 'columns'))->toBe(['time', 'precision', 'event', 'title', 'host', 'citations', 'review_state'])
        ->and(Json::column($t, 'key', 'available_columns'))->toContain('user_account', 'threat_actor', 'recorded_at');
    $s->viewer->get(TIMELINE.'?columns[]=nope')->assertUnprocessable();
    $s->viewer->get(TIMELINE.'?columns=event&columns=event')->assertUnprocessable();
});

it('refuses bad filters', function (): void {
    [$s] = busyIncident();

    foreach (['review_state=maybe', 'kind=dance', 'citations=some', 'from=yesterday', 'from=2026-11-28T02:00:00', 'host=bogus'] as $query) {
        $s->viewer->get(TIMELINE.'?'.$query)->assertUnprocessable();
    }
});

it('leaves tombstoned Events out and hides the Incident from outsiders', function (): void {
    [$s, $c] = busyIncident();
    $version = Event::query()->where('code', $c['spray'])->firstOrFail()->version;
    $s->analyst->delete(TimelineScene::BASE."/events/{$c['spray']}?version={$version}")->assertNoContent();

    $s->viewer->get(TIMELINE)->assertJsonPath('total', 4);
    $s->outsider->get(TIMELINE)->assertNotFound();
});
