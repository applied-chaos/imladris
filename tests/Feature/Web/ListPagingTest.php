<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ActionScene;
use Tests\Support\Bundles;
use Tests\Support\IndicatorScene;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

it('pages the Evidence list, newest first', function (): void {
    ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002');

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.items', 2)
        ->where('page.items.0.code', 'EV-002')
        ->where('page.total', 2)
        ->where('page.offset', 0)
        ->where('page.limit', 50));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?offset=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.items', 1)
        ->where('page.items.0.code', 'EV-001')
        ->where('page.offset', 1));
});

it('counts only the Evidence the filter matches', function (): void {
    ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002');

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?filter=EV-002')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.items', 1)
        ->where('page.total', 1));
});

it('counts Evidence by status over every page', function (): void {
    ObservationScene::make();
    ObservationScene::evidence('EV-001');
    ObservationScene::evidence('EV-002');
    ObservationScene::evidence('EV-003', EvidenceStatus::Pending);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?offset=2')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.items', 1)
        ->where('page.counts.registered', 2)
        ->where('page.counts.pending', 1)
        ->where('page.counts.failed', 0)
        ->where('page.counts.restricted', 0));
});

it('moves an offset past the end back to the last page', function (): void {
    ObservationScene::make();
    ObservationScene::evidence('EV-001');

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/evidence?offset=500')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.items', 1)
        ->where('page.offset', 0));
});

it('pages Findings newest first', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    foreach (['Initial access via VPN', 'Staging archive created'] as $statement) {
        $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => $statement, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    }

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.list.items.0.code', 'FD-002')
        ->where('page.list.items.1.code', 'FD-001')
        ->where('page.total', 2)
        ->where('page.limit', 50));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings?offset=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.list.items', 1)
        ->where('page.list.items.0.code', 'FD-001')
        ->where('page.list.counts.all', 2)
        ->where('page.offset', 1));
});

it('pages Indicators and Actions', function (string $uri, Closure $make): void {
    $s = ObservationScene::make();
    $make($s);

    Web::as(Web::named('viewer'))->get("/incidents/INC-0001/{$uri}?offset=1")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.list.items', 1)
        ->where('page.total', 2)
        ->where('page.offset', 1)
        ->where('page.limit', 50));
})->with([
    'indicators' => ['indicators', function (ObservationScene $s): void {
        IndicatorScene::indicator($s);
        IndicatorScene::indicator($s, ['pattern_type' => 'pcre', 'pattern' => '/evil\\.example/']);
    }],
    'actions' => ['actions', function (ObservationScene $s): void {
        ActionScene::action($s);
        ActionScene::action($s, ['name' => 'Reset the VPN passwords']);
    }],
]);

it('pages Imports newest first', function (): void {
    $s = ObservationScene::make();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'app-01')]))->assertCreated();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h2', 'fs-01')]))->assertCreated();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/imports?offset=1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('list.imports', 1)
        ->where('list.imports.0.code', 'IM-001')
        ->where('list.total', 2)
        ->where('list.offset', 1)
        ->where('list.limit', 50));
});
