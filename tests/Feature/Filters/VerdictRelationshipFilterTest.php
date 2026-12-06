<?php

declare(strict_types=1);

use App\Records\ReviewState;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/** @return list<string> codes the API lists for a filter */
function listed(ObservationScene $s, string $path, string $filter): array
{
    return Json::column($s->get($path.'?filter='.rawurlencode($filter))->assertOk(), 'code');
}

it('filters Verdicts by value, Observation, state, author, Tag and Category in SQL', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('ip_address', ['address' => '203.0.113.9']);
    $b = $s->record('domain_name', ['name' => 'evil.example']);
    $cite = ['citations' => [['evidence' => 'EV-001']]];
    $s->analyst->post("/api/incidents/INC-0001/observations/{$a}/verdicts", ['verdict' => 'malicious', ...$cite])->assertCreated();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$b}/verdicts", ['verdict' => 'benign', ...$cite])->assertCreated();
    $s->agent->post("/api/incidents/INC-0001/observations/{$b}/verdicts", ['verdict' => 'suspicious', ...$cite])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/verdicts/VD-001/tags', ['name' => 'key', 'color' => 'red'])->assertOk();

    expect(listed($s, 'verdicts', 'verdict:malicious'))->toBe(['VD-001'])
        ->and(listed($s, 'verdicts', "observation:{$b}"))->toBe(['VD-002', 'VD-003'])
        ->and(listed($s, 'verdicts', "observation:{$b} -verdict:benign"))->toBe(['VD-003'])
        ->and(listed($s, 'verdicts', 'state:proposed'))->toBe(['VD-003'])
        ->and(listed($s, 'verdicts', 'author:agent'))->toBe(['VD-003'])
        ->and(listed($s, 'verdicts', 'tag:key'))->toBe(['VD-001'])
        ->and(listed($s, 'verdicts', 'highlighted:yes'))->toBe(['VD-001'])
        ->and(listed($s, 'verdicts', 'highlighted:no'))->toBe(['VD-002', 'VD-003'])
        ->and(listed($s, 'verdicts', 'category:anything'))->toBe([])
        ->and(listed($s, 'verdicts', 'vd-002'))->toBe(['VD-002']);
    $s->get('verdicts?filter=verdict:nope')->assertUnprocessable()->assertJsonValidationErrors('filter');
    $s->get('verdicts?filter=colour:red')->assertUnprocessable();
});

it('keeps matching a tombstoned Observation on Verdicts and Relationships', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('ip_address', ['address' => '203.0.113.9']);
    $s->analyst->post("/api/incidents/INC-0001/observations/{$a}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    DB::table('observations')->where('code', $a)->update(['deleted_at' => now()]);

    expect(listed($s, 'verdicts', "observation:{$a}"))->toBe(['VD-001']);
});

it('filters Relationships by type, either end, state, Tag and author', function (): void {
    $s = ObservationScene::make();
    $h = $s->record('host', ['name' => 'fs-01']);
    $i = $s->record('ip_address', ['address' => '10.0.0.1']);
    $d = $s->record('domain_name', ['name' => 'evil.example']);
    ObservationScene::relate($h, $i, 'related-to');
    ObservationScene::relate($i, $d, 'resolves-to', ReviewState::Proposed);
    $s->analyst->post('/api/incidents/INC-0001/relationships/RL-002/tags', ['name' => 'c2', 'color' => 'blue'])->assertOk();

    expect(listed($s, 'relationships', 'type:resolves-to'))->toBe(['RL-002'])
        ->and(listed($s, 'relationships', "observation:{$i}"))->toBe(['RL-001', 'RL-002'])
        ->and(listed($s, 'relationships', "observation:{$h}"))->toBe(['RL-001'])
        ->and(listed($s, 'relationships', "observation:{$d}"))->toBe(['RL-002'])
        ->and(listed($s, 'relationships', "observation:{$i} -type:related-to"))->toBe(['RL-002'])
        ->and(listed($s, 'relationships', 'state:proposed'))->toBe(['RL-002'])
        ->and(listed($s, 'relationships', 'tag:c2'))->toBe(['RL-002'])
        ->and(listed($s, 'relationships', 'author:analyst'))->toBe(['RL-001', 'RL-002'])
        ->and(listed($s, 'relationships', 'author:agent'))->toBe([]);
    $s->get('relationships?filter=type:nonsense')->assertUnprocessable()->assertJsonValidationErrors('filter');
    expect(Json::column($s->get("relationships?observation={$h}&filter=type:related-to"), 'code'))->toBe(['RL-001']);
});
