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

    Web::as($investigator)->get("/incidents/{$incident->reference}/findings")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Findings/Index')->has('findings.items', 2)->where('findings.incident.reference', $incident->reference)->where('findings.truncated', false)->where('findings.type', null),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/findings?type=discovery")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('findings.items', 1)->where('findings.items.0.revision.statement', 'Scanned the network')->where('findings.type', 'discovery'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/findings?type=nonsense")->assertSessionHasErrors('type');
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

    Web::as($investigator)->get("/incidents/{$incident->reference}/findings/{$reference}")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Findings/Show')
            ->where('finding.assertion.revision.statement', 'Second wording')->where('finding.assertion.hypothesis', true)->where('finding.as_of', null)
            ->has('finding.revisions', 2)->where('finding.revisions.1.links.0.target_reference', $observation->reference),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/findings/{$reference}?as_of=2026-12-10T10:00:00Z")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('finding.assertion.revision.statement', 'First wording')->where('finding.assertion.is_current', false)->where('finding.assertion.hypothesis', false)->where('finding.as_of', '2026-12-10T10:00:00+00:00'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/findings/{$reference}?as_of=2026-12-10T08:00:00Z")->assertNotFound();
});

it('keeps both pages to people who may read Assertions on the Incident, and to the Incident of the Assertion', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator)))->assertCreated();
    $reference = Json::string($created, 'reference');
    $elsewhere = Incidents::create();
    Incidents::grant($investigator, $elsewhere, Role::Investigator);
    $outsider = Incidents::holding(Role::Investigator, Incidents::create());

    Web::as($outsider)->get("/incidents/{$incident->reference}/findings")->assertForbidden();
    Web::as($outsider)->get("/incidents/{$incident->reference}/findings/{$reference}")->assertForbidden();
    Web::as($investigator)->get("/incidents/{$elsewhere->reference}/findings/{$reference}")->assertNotFound();
    Web::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get("/incidents/{$incident->reference}/findings/{$reference}")->assertOk();
});
