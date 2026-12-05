<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Models\Principal;
use App\Review\Reviews;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

it('lists people for a Lead or Admin by username or name, never Agents', function (): void {
    $scene = ObservationScene::make();
    Principal::factory()->create(['username' => 'zoe.person', 'display_name' => 'Zoe Person']);
    Principal::factory()->create(['username' => 'adm', 'is_admin' => true]);

    expect($scene->lead->get('/api/principals?q=zoe')->assertOk()->json('principals'))->toBe([['username' => 'zoe.person', 'display_name' => 'Zoe Person']]);
    expect($scene->lead->get('/api/principals?q=PERSON')->json('principals.*.username'))->toBe(['zoe.person']);
    expect($scene->lead->get('/api/principals?limit=2')->json('principals'))->toHaveCount(2);
    expect(Api::as(Web::named('adm'))->get('/api/principals?q=zoe')->assertOk()->json('principals'))->toHaveCount(1);
    expect($scene->lead->get('/api/principals')->json('principals.*.username'))->not->toContain('agent:enrich');
});

it('refuses the directory to Analysts, Viewers and Agents and escapes wildcards', function (): void {
    $scene = ObservationScene::make();

    $scene->analyst->get('/api/principals')->assertForbidden();
    $scene->viewer->get('/api/principals')->assertForbidden();
    $scene->agent->get('/api/principals')->assertForbidden();
    expect($scene->lead->get('/api/principals?q=%25')->json('principals'))->toBe([]);
});

it('counts proposed claims across open Incidents the person may review', function (): void {
    $scene = ObservationScene::make();
    $scene->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Staging'])->assertCreated();
    $scene->agent->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'ws-9'])->assertCreated();

    expect($scene->analyst->get('/api/review-count')->assertOk()->json('count'))->toBe(2);
    expect($scene->lead->get('/api/review-count')->json('count'))->toBe(2);
    expect($scene->viewer->get('/api/review-count')->json('count'))->toBe(0);
    expect($scene->agent->get('/api/review-count')->json('count'))->toBe(0);
    expect($scene->outsider->get('/api/review-count')->json('count'))->toBe(0);
    Web::asNamed('analyst')->get('/incidents')->assertInertia(fn (AssertableInertia $p) => $p->where('review_total', 2));

    $version = Incident::query()->where('code', 'INC-0001')->firstOrFail()->version;
    $scene->lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
    expect($scene->analyst->get('/api/review-count')->json('count'))->toBe(0);
});

it('counts proposed claims per Incident in a fixed number of queries', function (): void {
    $scene = ObservationScene::make();
    $scene->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Staging'])->assertCreated();
    $ids = array_values(array_map(static fn (Incident $i): string => $i->id, Incident::query()->get()->all()));
    DB::enableQueryLog();
    $counts = app(Reviews::class)->proposedCounts($ids);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($counts[$ids[0]])->toBe(1)->and($queries)->toBeLessThanOrEqual(8);
});
