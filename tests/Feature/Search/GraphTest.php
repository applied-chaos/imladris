<?php

declare(strict_types=1);

use App\Graph\Neighbourhood;
use App\Records\ReviewState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const GRAPH = '/api/incidents/INC-0001/graph';

/**
 * A chain a - b - c - d - e of related-to Relationships, with a spur b - f.
 *
 * @return array{0: ObservationScene, 1: array<string, string>}
 */
function chain(): array
{
    $s = ObservationScene::make();
    $codes = [];
    foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $n) {
        $codes[$n] = $s->record('host', ['name' => "{$n}.corp"]);
    }
    foreach ([['a', 'b'], ['b', 'c'], ['c', 'd'], ['d', 'e'], ['b', 'f']] as [$x, $y]) {
        ObservationScene::relate($codes[$x], $codes[$y]);
    }

    return [$s, $codes];
}

/**
 * @param  TestResponse<Response>  $r
 * @return array<string, int>
 */
function depths(TestResponse $r): array
{
    $out = [];
    foreach (Json::rows($r, 'nodes') as $n) {
        assert(is_string($n['code']) && is_int($n['depth']));
        $out[$n['code']] = $n['depth'];
    }

    return $out;
}

it('walks the neighbourhood to the asked depth and counts what is hidden', function (): void {
    [$s, $c] = chain();

    $r = $s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=2')->assertOk();
    expect(depths($r))->toBe([$c['a'] => 0, $c['b'] => 1, $c['c'] => 2, $c['f'] => 2])
        ->and($r->json('next_hop_adds'))->toBe(1)
        ->and($r->json('total_observations'))->toBe(6)
        ->and($r->json('available_types'))->toBe(['related-to'])
        ->and(Json::rows($r, 'edges'))->toHaveCount(3);
    $hidden = array_column(Json::rows($r, 'nodes'), 'hidden_neighbours', 'code');
    expect($hidden[$c['c']])->toBe(1)->and($hidden[$c['f']])->toBe(0);

    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'])))->toHaveCount(4);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=3')))->toHaveCount(5);
});

it('opens one more hop at expanded nodes only', function (): void {
    [$s, $c] = chain();

    $r = $s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&expand[]='.$c['b']);
    expect(depths($r))->toBe([$c['a'] => 0, $c['b'] => 1, $c['c'] => 2, $c['f'] => 2]);
});

it('filters by Relationship type, window and review state, and never draws rejected records', function (): void {
    [$s, $c] = chain();
    ObservationScene::relate($c['a'], $c['e'], 'communicates-with', ReviewState::Proposed);
    ObservationScene::relate($c['a'], $c['d'], 'communicates-with', ReviewState::Rejected);

    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1')))->toBe([$c['a'] => 0, $c['b'] => 1, $c['e'] => 1]);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&review_state=accepted')))->toBe([$c['a'] => 0, $c['b'] => 1]);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&type[]=communicates-with')))->toBe([$c['a'] => 0, $c['e'] => 1]);
    $s->viewer->get(GRAPH.'?root='.$c['a'])->assertJsonPath('available_types', ['communicates-with', 'related-to']);

    DB::table('relationships')->where('code', 'RL-001')->update(['start_time' => '2026-01-10T00:00:00Z', 'stop_time' => '2026-01-11T00:00:00Z']);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&since=2026-02-01T00:00:00Z')))->not->toHaveKey($c['b']);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&until=2026-01-01T00:00:00Z')))->not->toHaveKey($c['b']);
    expect(depths($s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1&since=2026-01-10T12:00:00Z&until=2026-01-10T13:00:00Z')))->toHaveKey($c['b']);
});

it('hides rejected Observations and shows the Review State and Verdicts of the rest', function (): void {
    [$s, $c] = chain();
    $s->agent->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'g.corp'])->assertCreated();
    ObservationScene::relate($c['a'], 'HO-007');
    $s->analyst->post('/api/incidents/INC-0001/observations/'.$c['b'].'/verdicts', ['verdict' => 'malicious', 'citations' => [['evidence' => ObservationScene::evidence()->code]]])->assertCreated();
    DB::table('observations')->where('code', $c['f'])->update(['review_state' => 'rejected']);

    $r = $s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=1')->assertOk();
    $nodes = array_column(Json::rows($r, 'nodes'), null, 'code');
    expect($nodes)->not->toHaveKey($c['f'])
        ->and($nodes['HO-007']['review_state'])->toBe('proposed')->and($nodes['HO-007']['author_kind'])->toBe('agent');
    $r->assertJsonPath('nodes.1.code', $c['b'])->assertJsonPath('nodes.1.verdicts.0.verdict', 'malicious');
    $r2 = $s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=2');
    expect(depths($r2))->not->toHaveKey($c['f']);
});

it('shows Citations on edges but hides Restricted Evidence detail from members not named', function (): void {
    [$s, $c] = chain();
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'communicates-with', 'source' => $c['a'], 'target' => $c['f'], 'citations' => [['evidence' => ObservationScene::evidence()->code, 'locator' => 'row 9', 'excerpt' => 'secret']]])->assertCreated();
    $analyst = DB::table('principals')->where('username', 'analyst')->value('id');
    DB::table('evidence_named_members')->insert(['id' => (string) Str::uuid(), 'incident_id' => DB::table('incidents')->value('id'), 'evidence_id' => DB::table('evidence')->value('id'), 'principal_id' => $analyst, 'version' => 1, 'author_id' => $analyst, 'created_at' => now(), 'updated_at' => now()]);

    $cited = static function (Api $who) use ($s, $c): array {
        $edges = Json::rows($s->get('graph?root='.$c['a'].'&depth=1', $who), 'edges');
        $edge = array_values(array_filter($edges, static fn (array $e): bool => $e['type'] === 'communicates-with'))[0];
        assert(is_array($edge['citations']) && is_array($edge['citations'][0]));

        return $edge['citations'][0];
    };

    expect($cited($s->viewer))->toMatchArray(['evidence' => 'EV-001', 'restricted' => true, 'locator' => '', 'excerpt' => '', 'evidence_title' => ''])
        ->and($cited($s->analyst))->toMatchArray(['restricted' => false, 'locator' => 'row 9', 'excerpt' => 'secret']);
});

it('refuses outsiders, bad roots and bad parameters', function (): void {
    [$s, $c] = chain();

    $s->outsider->get(GRAPH.'?root='.$c['a'])->assertNotFound();
    $s->viewer->get(GRAPH.'?root=HO-099')->assertNotFound();
    $s->viewer->get(GRAPH)->assertUnprocessable();
    $s->viewer->get(GRAPH.'?root='.$c['a'].'&depth=4')->assertUnprocessable();
    $s->viewer->get(GRAPH.'?root='.$c['a'].'&review_state=nope')->assertUnprocessable();
});

it('reaches nothing beyond a root with no Relationships', function (): void {
    $s = ObservationScene::make();
    $h = $s->record('host', ['name' => 'lonely.corp']);

    $s->viewer->get(GRAPH.'?root='.$h)->assertOk()->assertJsonPath('next_hop_adds', 0)->assertJsonCount(1, 'nodes')->assertJsonCount(0, 'edges');
});

it('computes reach on a plain adjacency', function (): void {
    $adj = Neighbourhood::adjacency([['a', 'b'], ['b', 'c'], ['c', 'a'], ['c', 'd']]);

    $hood = Neighbourhood::reach($adj, 'a', 1);
    expect($hood->depths)->toBe(['a' => 0, 'b' => 1, 'c' => 1])->and($hood->nextHopAdds)->toBe(1);
});
