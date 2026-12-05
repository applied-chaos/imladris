<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Observations\Reach;
use App\Records\ReviewState;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return array{ObservationScene, string, string, string, string} */
function reachScene(ReviewState $install = ReviewState::Accepted): array
{
    $s = ObservationScene::make();
    $sw = $s->record('software', ['name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2']);
    $host = $s->record('host', ['name' => 'fs-01']);
    $exposure = $s->record('exposure', ['target' => $sw, 'weakness' => 'Signal handler race']);
    $rel = ObservationScene::relate($sw, $host, 'installed-on', $install)->code;

    return [$s, $sw, $host, $exposure, $rel];
}

function reachIncident(): Incident
{
    return Incident::query()->where('code', 'INC-0001')->firstOrFail();
}

/** @return list<ReviewState> */
function accepted(): array
{
    return [ReviewState::Accepted];
}

it('accepts Software as an Exposure target and Affects pair', function (): void {
    [$s, $sw, , $exposure] = reachScene();
    expect($s->get("observations/{$exposure}")->json('attributes.target'))->toBe($sw);
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => $exposure, 'weakness' => 'Signal handler race'])->assertUnprocessable();
});

it('reaches a Host through installed-on only while the Relationship counts', function (): void {
    [$s, , $host, $exposure, $rel] = reachScene(ReviewState::Proposed);
    $incident = reachIncident();

    expect(Reach::of($incident, accepted()))->toBe([]);
    $included = Reach::of($incident, [ReviewState::Accepted, ReviewState::Proposed]);
    expect($included)->toHaveCount(1)->and($included[0]->host)->toBe($host)->and($included[0]->exposure)->toBe($exposure)->and($included[0]->via)->toBe($rel);

    DB::table('relationships')->where('code', $rel)->update(['review_state' => 'accepted']);
    expect(Reach::of($incident, accepted()))->toHaveCount(1);

    DB::table('relationships')->where('code', $rel)->update(['review_state' => 'rejected']);
    expect(Reach::of($incident, [ReviewState::Accepted, ReviewState::Proposed]))->toBe([]);
});

it('reaches a Host through a Service naming the Software', function (): void {
    [$s, $sw, $host] = reachScene(ReviewState::Rejected);
    $service = $s->record('service', ['protocol' => 'tcp', 'port' => 22, 'host' => $host, 'software' => $sw]);

    $reach = Reach::of(reachIncident(), accepted());
    expect($reach)->toHaveCount(1)->and($reach[0]->via)->toBe($service);
});

it('shows reach on the Host and Exposure pages and the graph', function (): void {
    [$s, $sw, $host, $exposure, $rel] = reachScene();

    Web::asNamed('viewer')->get("/incidents/INC-0001/observations/{$host}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.reach', 1)->where('page.reach.0.exposure', $exposure)->where('page.reach.0.via', $rel)->where('page.reach.0.software', $sw));
    Web::asNamed('viewer')->get("/incidents/INC-0001/observations/{$exposure}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.reach', 1)->where('page.reach.0.host', $host));

    $graph = $s->get("graph?root={$host}&depth=3");
    $nodes = collect(Json::rows($graph, 'nodes'))->firstWhere('code', $host);
    expect($nodes['reach'] ?? null)->toHaveCount(1);

    $hit = collect(Json::rows($s->analyst->get('/api/incidents/INC-0001/search?q='.$exposure), 'hits'))->firstWhere('code', $exposure);
    expect($hit['title'] ?? null)->toContain($host);
});

it('keeps Support of claims citing the Exposure independent of reach', function (): void {
    [$s, , , $exposure, $rel] = reachScene();
    DB::table('relationships')->where('code', $rel)->update(['review_state' => 'rejected']);
    expect(Reach::of(reachIncident(), accepted()))->toBe([])
        ->and($s->get("observations/{$exposure}")->assertOk()->json('review_state'))->toBe('accepted');
});
