<?php

declare(strict_types=1);

use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;
use Tests\Support\Web;

use function Pest\Laravel\get;

const TAGS_PAGE = '/incidents/INC-0001/tags';

it('shows system Tags to an Admin and refuses everyone else', function (): void {
    Api::as(Principal::factory()->admin()->create())->post('/api/settings/tags', ['name' => 'legal-hold', 'color' => 'red', 'exportable' => true])->assertCreated();

    get('/settings/tags')->assertRedirect('/login');
    Web::as(Principal::factory()->create())->get('/settings/tags')->assertForbidden();
    Web::as(Principal::factory()->admin()->create())->get('/settings/tags')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Settings/Tags')
        ->has('page.tags', 2)
        ->where('page.tags.0.name', 'key')
        ->where('page.tags.1.name', 'legal-hold')
        ->where('page.tags.1.exportable', true)
        ->where('page.tags.1.uses', 0));
});

it('lists system and local Tags with uses and the manage flag by role', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'triage', 'color' => 'blue'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk();

    get(TAGS_PAGE)->assertRedirect('/login');
    Web::as(Web::named('outsider'))->get(TAGS_PAGE)->assertNotFound();
    Web::as(Web::named('lead'))->get(TAGS_PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Tags/Incident')
        ->has('page.tags', 2)
        ->where('page.tags.0.scope', 'system')
        ->where('page.tags.0.uses', 1)
        ->where('page.tags.1.name', 'triage')
        ->where('page.tags.1.scope', 'incident')
        ->where('page.tags.1.uses', 1)
        ->where('page.can_manage', true));
    foreach (['analyst', 'viewer'] as $name) {
        Web::as(Web::named($name))->get(TAGS_PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('page.can_manage', false));
    }
});

it('turns manage off once the Incident is closed', function (): void {
    ObservationScene::make();
    $lead = Web::named('lead');
    $version = Api::as($lead)->get('/api/incidents/INC-0001')->json('version');
    Api::as($lead)->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();

    Web::as($lead)->get(TAGS_PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('page.can_manage', false));
});
