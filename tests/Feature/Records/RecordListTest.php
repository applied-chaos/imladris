<?php

declare(strict_types=1);

use App\Observations\Observation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ActionScene;
use Tests\Support\Bundles;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const RECORDS = '/api/incidents/INC-0001/records';

/**
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function recordCodes(TestResponse $response): array
{
    $codes = array_map(static fn (array $r): string => is_string($r['code']) ? $r['code'] : '', Json::rows($response));
    sort($codes);

    return $codes;
}

/**
 * @param  TestResponse<Response>  $response
 * @return array<string, mixed>
 */
function rowOf(TestResponse $response, string $code): array
{
    foreach (Json::rows($response) as $row) {
        if ($row['code'] === $code) {
            return $row;
        }
    }

    throw new RuntimeException("No row {$code}");
}

function tagRecord(ObservationScene $s, string $segment, string $code, string $name, ?string $colour = null): void
{
    $s->analyst->post(TimelineScene::BASE."/{$segment}/{$code}/tags", array_filter(['name' => $name, 'color' => $colour]))->assertOk();
}

/** @return array{0: ObservationScene, 1: array<string, string>} */
function recordsScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    ObservationScene::relate($host, $ip);
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Beacon to rare host'])->assertCreated();
    $s->analyst->post(TimelineScene::BASE."/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $event = TimelineScene::event($s);
    TimelineScene::skew($s, $host, 60)->assertSuccessful();
    $indicator = IndicatorScene::indicator($s);
    $action = ActionScene::action($s);

    return [$s, compact('host', 'ip', 'event', 'indicator', 'action')];
}

it('lists every record type with the row shape', function (): void {
    [$s, $c] = recordsScene();
    tagRecord($s, 'observations', $c['host'], 'key');

    $res = $s->viewer->get(RECORDS)->assertOk();
    $types = array_unique(array_map(static fn (array $r): string => is_string($r['type']) ? $r['type'] : '', Json::rows($res)));
    sort($types);
    expect($types)->toBe(['clock_skew', 'course_of_action', 'event', 'evidence', 'finding', 'indicator', 'observation', 'relationship', 'verdict']);

    $host = rowOf($res, $c['host']);
    expect($host)->toBe([
        'type' => 'observation', 'code' => $c['host'], 'title' => 'fs-01', 'review_state' => 'accepted', 'tlp' => 'AMBER', 'pap' => 'AMBER',
        'tags' => [['name' => 'key', 'color' => 'amber', 'scope' => 'system']],
        'path' => "/incidents/INC-0001/observations/{$c['host']}",
    ]);
    $evidence = rowOf($res, 'EV-001');
    expect($evidence)->toHaveKey('review_state')->and($evidence['review_state'])->toBeNull();
    expect(rowOf($res, 'RL-001')['path'])->toBe("/incidents/INC-0001/observations/{$c['host']}");
});

it('filters by type, review state, author, tlp and text', function (): void {
    [$s, $c] = recordsScene();

    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding,indicator'))))->toBe(['FD-001', $c['indicator']]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('-type:observation type:observation,verdict'))))->toBe(['VD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:verdict review:accepted'))))->toBe(['VD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:verdict state:proposed'))))->toBe([]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding author:analyst'))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding author:agent'))))->toBe([]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding tlp:>=amber pap:amber'))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding tlp:red'))))->toBe([]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('beacon'))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('"FD-001"'))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding created:'.now()->format('Y-m-d')))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding updated:<2000-01-01'))))->toBe([]);
});

it('uses an effective TLP that follows the Incident default and overrides', function (): void {
    [$s] = recordsScene();
    $s->lead->put(TimelineScene::BASE.'/records/FD-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('tlp:red'))))->toBe(['FD-001']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:finding tlp:<red'))))->toBe([]);
});

it('filters by tag, negation and highlight across system and local tags', function (): void {
    [$s, $c] = recordsScene();
    tagRecord($s, 'observations', $c['host'], 'key');
    tagRecord($s, 'findings', 'FD-001', 'legal-hold', 'blue');
    tagRecord($s, 'events', $c['event'], 'legal-hold');
    tagRecord($s, 'indicators', $c['indicator'], 'plain');
    $res = fn (string $f) => recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode($f)));

    expect($res('tag:legal-hold'))->toBe([$c['event'], 'FD-001']);
    expect($res('tag:KEY'))->toBe([$c['host']]);
    expect($res('highlighted:yes'))->toBe([$c['event'], 'FD-001', $c['host']]);
    expect($res('type:indicator highlighted:no'))->toBe([$c['indicator']]);
    expect($res('type:finding,event -tag:legal-hold'))->toBe([]);
    expect($res('type:indicator -tag:legal-hold'))->toBe([$c['indicator']]);
    expect($res('tag:nothing-here'))->toBe([]);
    $s->viewer->get(RECORDS.'?filter='.urlencode('tag:Bad Name'))->assertOk();
    $s->viewer->get(RECORDS.'?filter='.urlencode('tag:bad!'))->assertStatus(422)->assertJsonPath('errors.filter.0', fn ($m): bool => is_string($m));

    $s->analyst->delete(TimelineScene::BASE.'/findings/FD-001/tags/legal-hold')->assertOk();
    expect($res('tag:legal-hold'))->toBe([$c['event']]);
});

it('filters by the Import that created a record', function (): void {
    $s = ObservationScene::make();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'imp-host')]))->assertCreated();
    $s->record('host', ['name' => 'manual-host']);

    expect(Json::column($s->viewer->get(RECORDS.'?filter='.urlencode('import:IM-001')), 'title'))->toBe(['imp-host']);
    expect(Json::column($s->viewer->get(RECORDS.'?filter='.urlencode('-import:IM-001')), 'title'))->toBe(['manual-host']);
    $s->viewer->get(RECORDS.'?filter=import:nope')->assertStatus(422);
});

it('pages with X-Total-Count and leaves out tombstones and merged Observations', function (): void {
    [$s, $c] = recordsScene();
    $total = count(Json::rows($s->viewer->get(RECORDS.'?limit=500')));

    $page = $s->viewer->get(RECORDS.'?limit=2&offset=1')->assertOk()->assertHeader('X-Total-Count', (string) $total);
    expect(Json::rows($page))->toHaveCount(2);
    $s->viewer->get(RECORDS.'?limit=0')->assertStatus(422);
    $s->viewer->get(RECORDS.'?limit=501')->assertStatus(422);

    $version = Observation::query()->where('code', $c['ip'])->value('version');
    $other = $s->record('ip_address', ['address' => '203.0.113.10']);
    DB::table('observations')->where('code', $other)->update(['merged_into_id' => DB::table('observations')->where('code', $c['ip'])->value('id')]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter=type:observation')))->not->toContain($other);

    $s->analyst->delete(TimelineScene::BASE.'/findings/FD-001?version=1')->assertSuccessful();
    expect(recordCodes($s->viewer->get(RECORDS.'?filter=type:finding')))->toBe([]);
    expect($version)->not->toBeNull();
});

it('rejects bad filters with 422 and non-members with 404', function (): void {
    [$s] = recordsScene();

    $s->viewer->get(RECORDS.'?filter=nope:1')->assertStatus(422)->assertJsonPath('errors.filter.0', 'Unknown filter field "nope"');
    $s->viewer->get(RECORDS.'?filter=type:alien')->assertStatus(422);
    $s->viewer->get(RECORDS.'?filter=review:maybe')->assertStatus(422);
    $s->outsider->get(RECORDS)->assertNotFound();
});

it('does not leak Restricted Evidence to members who are not named', function (): void {
    [$s] = recordsScene();
    ObservationScene::evidence('EV-002');
    $lead = DB::table('principals')->where('username', 'lead')->value('id');
    DB::table('evidence_named_members')->insert([
        'id' => (string) Str::uuid(), 'incident_id' => DB::table('incidents')->value('id'),
        'evidence_id' => DB::table('evidence')->where('code', 'EV-002')->value('id'),
        'principal_id' => $lead, 'version' => 1, 'author_id' => $lead, 'created_at' => now(), 'updated_at' => now(),
    ]);
    tagRecord($s, 'evidence', 'EV-001', 'shared');

    $hidden = rowOf($s->viewer->get(RECORDS), 'EV-002');
    expect($hidden['title'])->toBeNull()->and($hidden['tags'])->toBe([]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter=%22log+ev-002%22')))->toBe([]);
    expect(recordCodes($s->lead->get(RECORDS.'?filter=%22log+ev-002%22')))->toBe(['EV-002']);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter=EV-002')))->toBe(['EV-002']);

    DB::table('tag_uses')->insert([
        'id' => (string) Str::uuid(), 'incident_id' => DB::table('incidents')->value('id'), 'tag_id' => DB::table('tags')->where('name', 'shared')->value('id'),
        'taggable_type' => 'evidence', 'taggable_id' => DB::table('evidence')->where('code', 'EV-002')->value('id'),
        'version' => 1, 'author_id' => $lead, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(recordCodes($s->viewer->get(RECORDS.'?filter=tag:shared')))->toBe(['EV-001']);
    expect(recordCodes($s->lead->get(RECORDS.'?filter=tag:shared')))->toBe(['EV-001', 'EV-002']);
});

it('finds Indicators, Actions and tagged records in search', function (): void {
    [$s, $c] = recordsScene();
    $search = fn (string $q) => Json::rows($s->viewer->get(TimelineScene::BASE.'/search?q='.urlencode($q)), 'hits');
    $kinds = static fn (array $hits): array => array_map(static fn (mixed $h): string => ! is_array($h) ? '' : (is_string($h['kind']) ? $h['kind'] : '').':'.(is_string($h['code']) ? $h['code'] : ''), $hits);

    expect($kinds($search($c['indicator'])))->toContain("indicator:{$c['indicator']}");
    $name = DB::table('indicators')->where('code', $c['indicator'])->value('name');
    expect($kinds($search(is_string($name) ? $name : '')))->toContain("indicator:{$c['indicator']}");
    $pattern = DB::table('indicators')->where('code', $c['indicator'])->value('pattern');
    expect($kinds($search(is_string($pattern) ? substr($pattern, 1, 12) : '')))->toContain("indicator:{$c['indicator']}");
    $aName = DB::table('course_of_actions')->where('code', $c['action'])->value('name');
    expect($kinds($search(is_string($aName) ? $aName : '')))->toContain("action:{$c['action']}");
    expect($search($c['action'])[0]['path'])->toBe("/incidents/INC-0001/actions/{$c['action']}");

    tagRecord($s, 'findings', 'FD-001', 'zebra-case');
    $hits = $search('zebra');
    expect($kinds($hits))->toBe(['tag:FD-001']);
    expect($hits[0]['title'])->toBe('Beacon to rare host [tag: zebra-case]');
    expect($hits[0]['path'])->toBe('/incidents/INC-0001/findings/FD-001');
});

it('filters Observation lists by tag and highlight too', function (): void {
    [$s, $c] = recordsScene();
    tagRecord($s, 'observations', $c['host'], 'key');
    $res = fn (string $f) => Json::column($s->viewer->get(TimelineScene::BASE.'/observations?filter='.urlencode($f)), 'code');

    expect($res('highlighted:yes'))->toBe([$c['host']]);
    expect($res('tag:key'))->toBe([$c['host']]);
    expect($res('-highlighted:yes'))->toBe([$c['ip']]);
});

it('titles an Event row with its title, not its markdown description', function (): void {
    [$s] = recordsScene();
    $code = TimelineScene::event($s, ['title' => 'Beacon from app-01', 'description' => "## Beacon\n\n**Seen** on [app-01](https://example.test)"]);

    expect(rowOf($s->viewer->get(RECORDS.'?filter=type:event'), $code)['title'])->toBe('Beacon from app-01');
    expect(recordCodes($s->viewer->get(RECORDS.'?filter='.urlencode('type:event "Beacon from"'))))->toBe([$code]);
});
