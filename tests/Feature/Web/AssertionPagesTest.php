<?php

declare(strict_types=1);

use App\Incidents\Role;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Web;

use function Pest\Laravel\travel;

it('lists an Incident\'s Assertions and filters by type', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['statement' => 'Ran a payload']))->assertCreated();
    $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['type' => 'discovery', 'statement' => 'Scanned the network']))->assertCreated();

    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Assertions/Index')->has('assertions.items', 2)->where('assertions.incident.reference', $incident->reference)->where('assertions.truncated', false)->where('assertions.type', null),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions?type=discovery")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('assertions.items', 1)->where('assertions.items.0.revision.statement', 'Scanned the network')->where('assertions.type', 'discovery'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions?type=nonsense")->assertSessionHasErrors('type');
});

it('shows an Assertion with its support, Revisions and an as-of view', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $observation = Asserted::observation($incident, $investigator);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['statement' => 'First wording', 'links' => [Asserted::supports($observation)]]))->assertCreated();
    $reference = Json::string($created, 'reference');
    travel(2)->hours();
    Api::as($investigator)->patch(Asserted::path($incident, "/{$reference}"), ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Second wording', 'subject' => ['id' => $created->json('revision.subject.reference')]])->assertOk();

    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions/{$reference}")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Assertions/Show')
            ->where('detail.assertion.revision.statement', 'Second wording')->where('detail.assertion.hypothesis', true)->where('detail.as_of', null)
            ->has('detail.revisions', 2)->where('detail.revisions.1.links.0.target_reference', $observation->reference),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions/{$reference}?as_of=2026-12-10T10:00:00Z")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('detail.assertion.revision.statement', 'First wording')->where('detail.assertion.is_current', false)->where('detail.assertion.hypothesis', false)->where('detail.as_of', '2026-12-10T10:00:00+00:00'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/assertions/{$reference}?as_of=2026-12-10T08:00:00Z")->assertNotFound();
});

it('keeps both pages to people who may read Assertions on the Incident, and to the Incident of the Assertion', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator)))->assertCreated();
    $reference = Json::string($created, 'reference');
    $elsewhere = Incidents::create();
    Incidents::grant($investigator, $elsewhere, Role::Investigator);
    $outsider = Incidents::holding(Role::Investigator, Incidents::create());

    Web::as($outsider)->get("/incidents/{$incident->reference}/assertions")->assertForbidden();
    Web::as($outsider)->get("/incidents/{$incident->reference}/assertions/{$reference}")->assertForbidden();
    Web::as($investigator)->get("/incidents/{$elsewhere->reference}/assertions/{$reference}")->assertNotFound();
    Web::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get("/incidents/{$incident->reference}/assertions/{$reference}")->assertOk();
});
