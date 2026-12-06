<?php

declare(strict_types=1);

use App\Observations\Observation;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return list<string> codes the API lists for a filter */
function filtered(ObservationScene $s, string $filter, string $extra = ''): array
{
    $r = $s->get('observations?filter='.rawurlencode($filter).$extra)->assertOk();

    return Json::column($r, 'code');
}

it('filters by kind, state, author, text and negation in SQL', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $other = $s->record('host', ['name' => 'web-02']);
    $ip = $s->record('ip_address', ['address' => '10.0.0.1'], $s->agent);

    expect(filtered($s, 'kind:host'))->toBe([$host, $other])
        ->and(filtered($s, 'kind:host fs'))->toBe([$host])
        ->and(filtered($s, '"web-02"'))->toBe([$other])
        ->and(filtered($s, '-kind:host'))->toBe([$ip])
        ->and(filtered($s, 'state:proposed'))->toBe([$ip])
        ->and(filtered($s, 'author:agent'))->toBe([$ip])
        ->and(filtered($s, 'author:agent:triage-bot'))->toBe([$ip])
        ->and(filtered($s, 'author:agent:other'))->toBe([])
        ->and(filtered($s, 'author:analyst'))->toBe([$host, $other])
        ->and(filtered($s, '-author:analyst'))->toBe([$ip])
        ->and(filtered($s, 'kind:host', '&kind=ip_address'))->toBe([]);
});

it('compares effective TLP and PAP, falling back to the Incident default', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'a']);
    $b = $s->record('host', ['name' => 'b']);
    $c = $s->record('host', ['name' => 'c']);
    DB::table('observations')->where('code', $b)->update(['tlp' => 'RED', 'pap' => 'GREEN']);
    DB::table('observations')->where('code', $c)->update(['tlp' => 'GREEN']);

    expect(filtered($s, 'tlp:amber'))->toBe([$a])
        ->and(filtered($s, 'tlp:>=amber'))->toBe([$a, $b])
        ->and(filtered($s, 'tlp:<=green'))->toBe([$c])
        ->and(filtered($s, 'tlp:<amber'))->toBe([$c])
        ->and(filtered($s, 'tlp:>amber'))->toBe([$b])
        ->and(filtered($s, 'tlp:red'))->toBe([$b])
        ->and(filtered($s, '-tlp:red'))->toBe([$a, $c])
        ->and(filtered($s, 'pap:<=green'))->toBe([$b])
        ->and(filtered($s, 'pap:>=amber'))->toBe([$a, $c]);
});

it('filters created and updated by UTC day, comparator and range', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'a']);
    $b = $s->record('host', ['name' => 'b']);
    $c = $s->record('host', ['name' => 'c']);
    DB::table('observations')->where('code', $a)->update(['created_at' => '2026-01-01 23:59:59', 'updated_at' => '2026-03-01 00:00:00']);
    DB::table('observations')->where('code', $b)->update(['created_at' => '2026-01-02 00:00:00']);
    DB::table('observations')->where('code', $c)->update(['created_at' => '2026-02-10 12:00:00']);

    expect(filtered($s, 'created:2026-01-01'))->toBe([$a])
        ->and(filtered($s, 'created:>=2026-01-02'))->toBe([$b, $c])
        ->and(filtered($s, 'created:>2026-01-02'))->toBe([$c])
        ->and(filtered($s, 'created:<=2026-01-02'))->toBe([$a, $b])
        ->and(filtered($s, 'created:<2026-01-02'))->toBe([$a])
        ->and(filtered($s, 'created:2026-01-02..2026-02-10'))->toBe([$b, $c])
        ->and(filtered($s, '-created:2026-01-02..2026-02-10'))->toBe([$a])
        ->and(filtered($s, 'updated:2026-03-01'))->toBe([$a]);
});

it('filters by live Citations', function (): void {
    $s = ObservationScene::make();
    $cited = $s->record('host', ['name' => 'cited']);
    $bare = $s->record('host', ['name' => 'bare']);
    ObservationScene::evidence();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$cited}/citations", ['evidence' => 'EV-001'])->assertCreated();

    expect(filtered($s, 'cited:yes'))->toBe([$cited])
        ->and(filtered($s, 'cited:no'))->toBe([$bare])
        ->and(filtered($s, '-cited:yes'))->toBe([$bare]);
});

it('filters by the Import that created an Observation', function (): void {
    $s = ObservationScene::make();
    $manual = $s->record('host', ['name' => 'manual']);
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'imported-01')]))->assertCreated();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'imported-01'), Bundles::host('h2', 'imported-02')], 'second'))->assertCreated();
    $imported = Observation::query()->where('name', 'imported-01')->value('code');
    $second = Observation::query()->where('name', 'imported-02')->value('code');
    assert(is_string($imported) && is_string($second));

    expect(filtered($s, 'import:IM-001'))->toBe([$imported])
        ->and(filtered($s, 'import:im-002'))->toBe([$second])
        ->and(filtered($s, '-import:IM-001'))->toBe([$manual, $second])
        ->and(filtered($s, 'import:IM-009'))->toBe([]);
});

it('pages with limit and offset and reports the total in a header', function (): void {
    $s = ObservationScene::make();
    $codes = [];
    foreach (['a', 'b', 'c', 'd'] as $n) {
        $codes[] = $s->record('host', ['name' => $n]);
    }

    $page = $s->get('observations?filter=kind:host&limit=2&offset=1')->assertOk()->assertHeader('X-Total-Count', '4');
    expect(Json::column($page, 'code'))->toBe([$codes[1], $codes[2]]);
    $s->get('observations')->assertHeader('X-Total-Count', '4')->assertJsonCount(4);
    $s->get('observations?limit=501')->assertUnprocessable()->assertJsonValidationErrors('limit');
    $s->get('observations?limit=0')->assertUnprocessable();
});

it('answers 422 naming the field for unknown fields and bad values', function (string $filter, string $message): void {
    $s = ObservationScene::make();
    $s->get('observations?filter='.rawurlencode($filter))->assertUnprocessable()->assertJsonPath('errors.filter.0', $message);
})->with([
    ['foo:bar', 'Unknown filter field "foo"'],
    ['tlp:purple', 'Bad value "purple" for "tlp"'],
    ['tlp:1..2', 'Bad value "1..2" for "tlp"'],
    ['kind:>=host', 'Bad value ">=host" for "kind"'],
    ['created:2026-13-40', 'Bad value "2026-13-40" for "created"'],
    ['import:003', 'Bad value "003" for "import"'],
    ['cited:maybe', 'Bad value "maybe" for "cited"'],
    ['state:', 'Bad value "" for "state"'],
]);

it('echoes the filter on the page, filters in SQL, and renders a bad filter with an error and no rows', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);
    $s->record('ip_address', ['address' => '10.0.0.1']);

    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?filter='.rawurlencode('kind:host -tlp:red'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 1)->where('list.filter', 'kind:host -tlp:red')
            ->where('list.filter_error', null)->where('list.kind_counts.ip_address', 1));
    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?filter=nope:1')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 0)->has('list.rows', 0)
            ->where('list.filter_error', 'Unknown filter field "nope"')->where('list.live', 2));
    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?filter=kind:host&q=zzz')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 0));
});
