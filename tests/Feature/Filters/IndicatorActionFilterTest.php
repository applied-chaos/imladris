<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\ActionScene;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return list<string> */
function indicatorCodes(ObservationScene $s, string $filter, string $extra = ''): array
{
    return Json::column($s->get('indicators?filter='.rawurlencode($filter).$extra)->assertOk(), 'code', 'items');
}

/** @return list<string> */
function actionCodes(ObservationScene $s, string $filter, string $extra = ''): array
{
    return Json::column($s->get('actions?filter='.rawurlencode($filter).$extra)->assertOk(), 'code', 'items');
}

it('filters Indicators by type, validity, tag, state and text, and keeps the counts over all', function (): void {
    $s = ObservationScene::make();
    $live = IndicatorScene::indicator($s, ['name' => 'Beacon', 'valid_until' => '2999-01-01T00:00:00Z']);
    $old = IndicatorScene::indicator($s, ['name' => 'Old rule', 'pattern' => "[ipv4-addr:value = '198.51.100.1']", 'valid_from' => '2020-01-01T00:00:00Z', 'valid_until' => '2020-02-01T00:00:00Z']);
    $rule = IndicatorScene::indicator($s, ['name' => 'Yara hit', 'pattern_type' => 'yara', 'pattern' => 'rule x { condition: true }'], $s->agent);
    $s->analyst->post(IndicatorScene::BASE."/{$live}/tags", ['name' => 'c2', 'color' => 'red'])->assertOk();

    expect(indicatorCodes($s, 'valid:expired'))->toBe([$old])
        ->and(indicatorCodes($s, 'valid:current'))->toBe([$live, $rule])
        ->and(indicatorCodes($s, '-valid:current'))->toBe([$old])
        ->and(indicatorCodes($s, 'pattern_type:yara'))->toBe([$rule])
        ->and(indicatorCodes($s, 'tag:c2'))->toBe([$live])
        ->and(indicatorCodes($s, 'highlighted:yes'))->toBe([$live])
        ->and(indicatorCodes($s, 'state:proposed'))->toBe([$rule])
        ->and(indicatorCodes($s, 'author:agent'))->toBe([$rule])
        ->and(indicatorCodes($s, 'old'))->toBe([$old])
        ->and(indicatorCodes($s, 'category:detection'))->toBe([])
        ->and(indicatorCodes($s, 'valid:current', '&pattern_type=stix'))->toBe([$live]);

    $r = $s->get('indicators?filter='.rawurlencode('valid:expired'))->assertOk();
    expect($r->json('counts'))->toBe(['all' => 3, 'current' => 2, 'expired' => 1]);
});

it('refuses a bad Indicator filter with 422 on filter', function (): void {
    $s = ObservationScene::make();
    $s->get('indicators?filter=nope:1')->assertUnprocessable()->assertJsonValidationErrors('filter');
    $s->get('indicators?filter=valid:later')->assertUnprocessable()->assertJsonValidationErrors('filter');
});

it('answers the Indicator page with rows or an empty list and the error', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);
    Web::asNamed('viewer')->get('/incidents/INC-0001/indicators?filter='.rawurlencode('valid:expired'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('page.filter', 'valid:expired')->has('page.list.items', 0)->where('page.filter_error', null));
    Web::asNamed('viewer')->get('/incidents/INC-0001/indicators?filter=nope:1')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->has('page.list.items', 0)->where('page.list.counts.all', 1)->where('page.filter_error', 'Unknown filter field "nope"'));
});

it('filters Courses of Action by status, owner, tag and text, and keeps the per-status counts', function (): void {
    $s = ObservationScene::make();
    $a = ActionScene::action($s, ['name' => 'Isolate fs-01', 'owner' => 'analyst']);
    $b = ActionScene::action($s, ['name' => 'Reset passwords', 'status' => 'in_progress']);
    $c = ActionScene::action($s, ['name' => 'Patch', 'status' => 'abandoned', 'owner' => 'lead'], $s->agent);
    $s->analyst->post(ActionScene::BASE."/{$b}/tags", ['name' => 'urgent', 'color' => 'amber'])->assertOk();

    expect(actionCodes($s, 'status:planned'))->toBe([$a])
        ->and(actionCodes($s, '-status:planned'))->toBe([$b, $c])
        ->and(actionCodes($s, 'owner:analyst'))->toBe([$a])
        ->and(actionCodes($s, 'owner:Lead'))->toBe([$c])
        ->and(actionCodes($s, 'owner:none'))->toBe([$b])
        ->and(actionCodes($s, 'tag:urgent'))->toBe([$b])
        ->and(actionCodes($s, 'highlighted:yes'))->toBe([$b])
        ->and(actionCodes($s, 'state:proposed'))->toBe([$c])
        ->and(actionCodes($s, 'passwords'))->toBe([$b])
        ->and(actionCodes($s, 'category:detection'))->toBe([])
        ->and(actionCodes($s, 'status:planned', '&owner=analyst'))->toBe([$a])
        ->and(actionCodes($s, 'status:planned', '&owner=lead'))->toBe([]);

    $r = $s->get('actions?filter='.rawurlencode('status:planned'))->assertOk();
    expect($r->json('counts'))->toBe(['all' => 3, 'planned' => 1, 'in_progress' => 1, 'done' => 0, 'abandoned' => 1]);
});

it('refuses a bad action filter with 422 on filter and answers the page', function (): void {
    $s = ObservationScene::make();
    ActionScene::action($s);
    $s->get('actions?filter=status:soon')->assertUnprocessable()->assertJsonValidationErrors('filter');
    Web::asNamed('viewer')->get('/incidents/INC-0001/actions?filter=status:done')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('page.filter', 'status:done')->has('page.list.items', 0)->where('page.filter_error', null));
    Web::asNamed('viewer')->get('/incidents/INC-0001/actions?filter=nope:1')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->has('page.list.items', 0)->where('page.list.counts.all', 1)->where('page.filter_error', 'Unknown filter field "nope"'));
});
