<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\IndicatorScene;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

use function Pest\Laravel\get;

const INDICATOR_PAGES = ['/incidents/INC-0001/indicators', '/incidents/INC-0001/indicators/IN-001', '/incidents/INC-0001/indicators/new', '/incidents/INC-0001/indicators/IN-001/edit'];

it('sends guests to login and hides the pages from non-members', function (string $uri): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);

    get($uri)->assertRedirect('/login');
    Web::as(Web::named('outsider'))->get($uri)->assertNotFound();
})->with(INDICATOR_PAGES);

it('lists Indicators with counts, filters and the write flag', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);
    IndicatorScene::indicator($s, ['pattern_type' => 'pcre', 'pattern' => '/evil\\.example/', 'valid_from' => '2020-01-01T00:00:00Z', 'valid_until' => '2020-02-01T00:00:00Z']);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/indicators')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Indicators/Index')
        ->has('page.list.items', 2)
        ->where('page.list.counts.expired', 1)
        ->where('page.can_write', false));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators?valid=expired&pattern_type=pcre')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.list.items', 1)
        ->where('page.list.items.0.expired', true)
        ->where('page.pattern_type', 'pcre')
        ->where('page.valid', 'expired')
        ->where('page.can_write', true));
});

it('shows an Indicator and keeps the forms for writers', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/indicators/IN-001')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Indicators/Show')->where('page.detail.indicator.code', 'IN-001')->where('page.can_write', false));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/indicators/new')->assertForbidden();
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/new')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Indicators/Form')->where('page.detail', null)->where('page.agent', false));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/IN-001/edit')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Indicators/Form')->where('page.detail.indicator.code', 'IN-001'));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/IN-099')->assertNotFound();
});

it('sends a writer to the list when the Incident is closed', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);
    $lead = Web::named('lead');

    $version = Api::as($lead)->get('/api/incidents/INC-0001')->json('version');
    Api::as($lead)->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/new')->assertRedirect('/incidents/INC-0001/indicators');
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/IN-001/edit')->assertRedirect('/incidents/INC-0001/indicators');
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/indicators/IN-001')->assertInertia(fn (AssertableInertia $page) => $page->where('page.can_write', false));
});
