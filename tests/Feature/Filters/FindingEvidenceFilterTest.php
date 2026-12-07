<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

const FIL_BASE = '/api/incidents/INC-0001';

/**
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function filteredCodes(TestResponse $response, ?string $key = null): array
{
    return Json::column($response, 'code', $key);
}

/** @param  TestResponse<Response>  $response */
function highlightOf(TestResponse $response, ?string $key, string $code): mixed
{
    $rows = $key === null ? $response->json() : $response->json($key);
    assert(is_array($rows));
    foreach ($rows as $row) {
        if (is_array($row) && $row['code'] === $code) {
            return $row['highlight'];
        }
    }

    throw new LogicException($code);
}

it('filters Findings by state, confidence, support, tag and text, and reports bad filters', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(FIL_BASE.'/findings', ['statement' => 'Backed', 'confidence' => 80, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->analyst->post(FIL_BASE.'/findings', ['statement' => 'Bare', 'confidence' => 30])->assertCreated();
    $s->analyst->post(FIL_BASE.'/findings', ['statement' => 'Unrated'])->assertCreated();
    $s->analyst->post(FIL_BASE.'/findings/FD-002/tags', ['name' => 'hot', 'color' => 'red'])->assertOk();
    $get = static fn (string $f): array => filteredCodes($s->viewer->get(FIL_BASE.'/findings?filter='.urlencode($f)), 'items');

    expect($get('confidence:>=60'))->toBe(['FD-001'])
        ->and($get('confidence:20..40'))->toBe(['FD-002'])
        ->and($get('support:supported'))->toBe(['FD-001'])
        ->and($get('-support:supported'))->toHaveCount(2)
        ->and($get('tag:hot'))->toBe(['FD-002'])
        ->and($get('highlighted:yes'))->toBe(['FD-002'])
        ->and($get('state:accepted bare'))->toBe(['FD-002'])
        ->and($get('author:analyst'))->toHaveCount(3)
        ->and($get('tlp:>=amber'))->toHaveCount(3)
        ->and($get('created:>=2000-01-01'))->toHaveCount(3);

    $both = $s->viewer->get(FIL_BASE.'/findings?support=unsupported&filter='.urlencode('confidence:>=0'))->assertOk();
    expect(Json::column($both, 'code', 'items'))->toBe(['FD-002'])->and($both->json('counts.all'))->toBe(3);
    expect(highlightOf($s->viewer->get(FIL_BASE.'/findings'), 'items', 'FD-002'))->toBe('red');
    foreach (['category:x', 'confidence:abc', 'support:all', 'nope:1'] as $bad) {
        $s->viewer->get(FIL_BASE.'/findings?filter='.urlencode($bad))->assertUnprocessable()->assertJsonValidationErrors('filter');
    }
});

it('shows the Findings page filter and its error', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FIL_BASE.'/findings', ['statement' => 'One'])->assertCreated();
    $s->analyst->post(FIL_BASE.'/findings', ['statement' => 'Two', 'confidence' => 90])->assertCreated();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings?filter=confidence:>=50')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.list.items', 1)->where('page.list.filter', 'confidence:>=50')->where('page.list.filter_error', null)->where('page.list.counts.all', 2));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings?filter=nope:1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.list.items', 0)->where('page.list.counts.all', 2)->where('page.list.filter_error', fn (string $m): bool => $m !== ''));
});

it('filters Evidence by status, type, restricted, tag and text, with highlight', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002', EvidenceStatus::Failed);
    $s->analyst->post(FIL_BASE.'/evidence/EV-001/tags', ['name' => 'hot', 'color' => 'blue'])->assertOk();
    $s->lead->put(FIL_BASE.'/evidence/EV-002/restriction', ['named_members' => ['lead', 'analyst']])->assertOk();
    $get = static fn (string $f): array => filteredCodes($s->lead->get(FIL_BASE.'/evidence?filter='.urlencode($f)));

    expect($get('status:failed'))->toBe(['EV-002'])
        ->and($get('type:log_extract'))->toHaveCount(2)
        ->and($get('restricted:yes'))->toBe(['EV-002'])
        ->and($get('restricted:no'))->toBe(['EV-001'])
        ->and($get('tag:hot'))->toBe(['EV-001'])
        ->and($get('highlighted:yes'))->toBe(['EV-001'])
        ->and($get('author:analyst'))->toHaveCount(2)
        ->and($get('vpn.log'))->toHaveCount(2);
    expect(highlightOf($s->lead->get(FIL_BASE.'/evidence'), null, 'EV-001'))->toBe('blue');
    $s->lead->get(FIL_BASE.'/evidence?filter=nope:1')->assertUnprocessable()->assertJsonValidationErrors('filter');
});

it('never lets filters reveal a Restricted item to a member who is not named', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002');
    $s->analyst->post(FIL_BASE.'/evidence/EV-002/tags', ['name' => 'secret-tag', 'color' => 'red'])->assertOk();
    $s->lead->put(FIL_BASE.'/evidence/EV-002/restriction', ['named_members' => ['analyst']])->assertOk();
    $viewer = static fn (string $f): array => filteredCodes($s->viewer->get(FIL_BASE.'/evidence?filter='.urlencode($f)));

    // Title, filename, tag, highlight, status, type and collector never match; the code and hash do.
    foreach (['"Log EV-002"', 'vpn.log', 'tag:secret-tag', 'highlighted:yes', 'status:registered', 'type:log_extract', 'author:analyst'] as $f) {
        expect($viewer($f))->not->toContain('EV-002', $f);
    }
    expect($viewer('EV-002'))->toBe(['EV-002'])->and($viewer('restricted:yes'))->toBe(['EV-002']);
    $rows = Api::rows($s->viewer->get(FIL_BASE.'/evidence?filter=restricted:yes'));
    expect($rows)->toHaveCount(1)->and($rows[0])->toHaveKey('view', 'restricted')->and(array_key_exists('title', $rows[0]) || array_key_exists('tags', $rows[0]))->toBeFalse();
    expect(filteredCodes($s->analyst->get(FIL_BASE.'/evidence?filter=tag:secret-tag')))->toBe(['EV-002']);
});

it('shows the Evidence page filter and its error', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002', EvidenceStatus::Failed);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?filter=status:failed')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.items', 1)->where('page.filter', 'status:failed')->where('page.filter_error', null));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?filter=nope:1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.items', 0)->where('page.filter_error', fn (string $m): bool => $m !== ''));
});
