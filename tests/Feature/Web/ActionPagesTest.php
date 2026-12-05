<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\ActionScene;
use Tests\Support\Api;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

use function Pest\Laravel\get;

const ACTION_PAGES = ['/incidents/INC-0001/actions', '/incidents/INC-0001/actions/CA-001', '/incidents/INC-0001/actions/new', '/incidents/INC-0001/actions/CA-001/edit'];

it('sends guests to login and hides the pages from non-members', function (string $uri): void {
    $s = ObservationScene::make();
    ActionScene::action($s);

    get($uri)->assertRedirect('/login');
    Web::as(Web::named('outsider'))->get($uri)->assertNotFound();
})->with(ACTION_PAGES);

it('lists actions with counts and the write flag', function (): void {
    $s = ObservationScene::make();
    ActionScene::action($s, ['due' => '2020-01-01']);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/actions')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Actions/Index')
        ->where('page.list.counts.planned', 1)
        ->where('page.list.items.0.overdue', true)
        ->where('page.can_write', false));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/actions')->assertInertia(fn (AssertableInertia $page) => $page->where('page.can_write', true));
});

it('keeps the forms for writers and prefills a target', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ActionScene::action($s);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/actions/new')->assertForbidden();
    Web::as(Web::named('analyst'))->get("/incidents/INC-0001/actions/new?target={$host}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Actions/Form')
        ->where('page.detail', null)
        ->where('page.prefill.code', $host)
        ->where('page.prefill.relation', 'remediates')
        ->where('page.owners', ['analyst', 'lead', 'viewer']));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/actions/new?target=HO-099')->assertInertia(fn (AssertableInertia $page) => $page->where('page.prefill', null));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/actions/CA-001/edit')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Actions/Form')->where('page.detail.action.code', 'CA-001'));
});

it('sends a writer to the list when the Incident is closed and lists open actions on the status page', function (): void {
    $s = ObservationScene::make();
    ActionScene::action($s);
    ActionScene::action($s, ['name' => 'Done already', 'status' => 'done']);
    $lead = Web::named('lead');

    Web::as($lead)->get('/incidents/INC-0001/status')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('status.open_actions', 1)->where('status.open_actions.0.code', 'CA-001'));

    $version = Api::as($lead)->get('/api/incidents/INC-0001')->json('version');
    Api::as($lead)->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/actions/new')->assertRedirect('/incidents/INC-0001/actions');
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/actions/CA-001')->assertInertia(fn (AssertableInertia $page) => $page->where('page.can_write', false));
});
