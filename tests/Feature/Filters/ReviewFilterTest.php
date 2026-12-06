<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return list<string> codes the queue lists for a filter */
function queued(ObservationScene $s, string $filter): array
{
    return Json::column($s->get('review?filter='.rawurlencode($filter))->assertOk(), 'code', 'items');
}

/** @return array{0: ObservationScene, 1: string, 2: string} */
function filterQueue(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $domain = $s->record('domain_name', ['name' => 'evil.example'], $s->agent);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9'], $s->agent);
    $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Spray', 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->agent->post("/api/incidents/INC-0001/observations/{$domain}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    return [$s, $domain, $ip];
}

it('filters the queue per kind in SQL with the shared grammar and leaves the counts alone', function (): void {
    [$s, $domain, $ip] = filterQueue();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/tags", ['name' => 'key', 'color' => 'red'])->assertOk();
    $s->analyst->post('/api/incidents/INC-0001/findings/FD-001/tags', ['name' => 'key'])->assertOk();

    expect(queued($s, 'kind:finding'))->toBe(['FD-001'])
        ->and(queued($s, '-kind:observation'))->toEqualCanonicalizing(['FD-001', 'VD-001'])
        ->and(queued($s, 'tag:key'))->toEqualCanonicalizing(['FD-001', $ip])
        ->and(queued($s, 'highlighted:yes'))->toEqualCanonicalizing(['FD-001', $ip])
        ->and(queued($s, 'agent:agent'))->toHaveCount(4)
        ->and(queued($s, 'author:agent:triage-bot'))->toHaveCount(4)
        ->and(queued($s, 'agent:analyst'))->toBe([])
        ->and(queued($s, 'state:proposed'))->toHaveCount(4)
        ->and(queued($s, 'state:accepted'))->toBe([])
        ->and(queued($s, 'category:detection'))->toBe([])
        ->and(queued($s, 'spray'))->toBe(['FD-001'])
        ->and(queued($s, "kind:observation {$domain}"))->toBe([$domain]);
    $r = $s->get('review?filter=kind:finding')->assertOk();
    expect($r->json('counts.all'))->toBe(4)->and($r->json('counts.observation'))->toBe(2)
        ->and($r->json('items.0.tags'))->toBe([['name' => 'key', 'color' => 'amber', 'scope' => 'system']]);
});

it('filters the queue by Import and Category, and a Category only reaches Observations and Events', function (): void {
    [$s] = filterQueue();
    $host = $s->record('host', ['name' => 'fs-01', 'category' => 'server'], $s->agent);
    Bundles::push($s->agent, Bundles::make([Bundles::host('h1', 'imp-01')]))->assertCreated();

    expect(queued($s, 'import:IM-001'))->toHaveCount(1)
        ->and(queued($s, '-import:IM-001'))->toHaveCount(5)
        ->and(queued($s, 'import:IM-009'))->toBe([])
        ->and(queued($s, 'category:server'))->toBe([$host])
        ->and(queued($s, 'category:server -kind:finding'))->toBe([$host]);
});

it('refuses a bad filter with 422 on filter', function (): void {
    [$s] = filterQueue();

    $s->get('review?filter=kind:nope')->assertUnprocessable()->assertJsonValidationErrors('filter');
    $s->get('review?filter=import:xx')->assertUnprocessable();
    $s->get('review?filter=nofield:x')->assertUnprocessable();
});

it('shows the filtered queue on the page and an error with empty rows for a bad filter', function (): void {
    filterQueue();
    $viewer = Web::as(Web::named('viewer'));

    $viewer->get('/incidents/INC-0001/review?filter=kind:finding')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Review/Index')->where('filter', 'kind:finding')->where('filter_error', null)
        ->has('queue.items', 1)->where('queue.counts.all', 4));
    $viewer->get('/incidents/INC-0001/review?filter=kind:nope')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('queue.items', 0)->where('queue.counts.all', 4)->whereNot('filter_error', null));
});
