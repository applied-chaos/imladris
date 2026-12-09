<?php

declare(strict_types=1);

use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Acted;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;
use Tests\Support\Web;

it('lists an Incident\'s Investigations and filters by status', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $file = Acted::server('FILE-01', $investigator);
    $api = Api::as($investigator);
    $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $paused = $api->post(Investigated::path($incident), Investigated::body($file, ['question' => 'Second?']))->assertCreated();
    $api->patch(Investigated::of($incident, $paused), Investigated::revision($paused, ['status' => 'paused']))->assertOk();

    Web::as($investigator)->get("/incidents/{$incident->reference}/investigations")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Investigations/Index')->has('investigations.items', 2)->where('investigations.incident.reference', $incident->reference)->where('investigations.truncated', false)->where('investigations.status', null),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/investigations?status=paused")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('investigations.items', 1)->where('investigations.items.0.question', 'Second?')->where('investigations.status', 'paused'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/investigations?status=nonsense")->assertSessionHasErrors('status');
});

it('shows an Investigation as its Briefing', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body(Acted::server('FILE-01', $investigator)))->assertCreated();
    Api::as($investigator)->post(Investigated::of($incident, $created, '/questions'), ['question' => 'Which share first?'])->assertCreated();

    Web::as($investigator)->get("/incidents/{$incident->reference}/investigations/".Json::string($created, 'reference'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Investigations/Show')
            ->where('page.incident.reference', $incident->reference)->where('page.briefing.investigation.question', 'How did the attacker reach the file server?')
            ->has('page.briefing.open_questions', 1)->has('page.briefing.entities', 1)->has('page.briefing.history', 1),
    );
});

it('shows the Briefing as of a time, and 404s before the Investigation existed', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body(Acted::server('FILE-01', $investigator)))->assertCreated();
    Api::as($investigator)->post(Investigated::of($incident, $created, '/questions'), ['question' => 'Which share first?'])->assertCreated();
    $path = "/incidents/{$incident->reference}/investigations/".Json::string($created, 'reference');

    Web::as($investigator)->get("{$path}?as_of=2001-01-01T00:00:00Z")->assertNotFound();
    Web::as($investigator)->get($path.'?as_of='.rawurlencode(now()->subYears(1)->toIso8601String()))->assertNotFound();
    Web::as($investigator)->get($path.'?as_of='.rawurlencode(now()->addMinute()->toIso8601String()))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('page.briefing.as_of')->has('page.briefing.open_questions', 1),
    );
});

it('keeps both pages to people who may read Investigations on the Incident, and to its own Incident', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body(Acted::server('FILE-01', $investigator)))->assertCreated();
    $reference = Json::string($created, 'reference');
    $elsewhere = Incidents::create();
    Incidents::grant($investigator, $elsewhere, Role::Investigator);
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $incident);

    foreach ([$stakeholder, Incidents::holding(Role::Investigator, Incidents::create())] as $caller) {
        Web::as($caller)->get("/incidents/{$incident->reference}/investigations")->assertForbidden();
        Web::as($caller)->get("/incidents/{$incident->reference}/investigations/{$reference}")->assertForbidden();
    }
    Web::as($investigator)->get("/incidents/{$elsewhere->reference}/investigations/{$reference}")->assertNotFound();
});
