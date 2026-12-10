<?php

declare(strict_types=1);

use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Reported;
use Tests\Support\Reviewed;
use Tests\Support\Web;

it('shows the report as of a time with the Published Reports, and offers publishing to Reviewers only', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $reviewer = Incidents::holding(Role::Reviewer, $incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [], ['statement' => 'Seen on the host.']);
    Reviewed::review(Api::as($reviewer), $incident, $reference, $revision)->assertCreated();
    Reviewed::at('10:00:00');
    Api::as($reviewer)->post(Reported::publishPath($incident), [])->assertCreated();

    Web::as($reviewer)->get("/incidents/{$incident->reference}/reports")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Reports/Index')
            ->where('page.incident.reference', $incident->reference)->where('page.as_of', null)
            ->has('page.view.report.conclusions', 1)->where('page.view.report.conclusions.0.statement', 'Seen on the host.')
            ->has('page.published', 1)->has('page.incident.capabilities', fn (AssertableInertia $c) => $c->etc()),
    );
    Web::as($reviewer)->get("/incidents/{$incident->reference}/reports?as_of=2026-12-10T08:00:00Z")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('page.view.report.conclusions', 0)->where('page.as_of', '2026-12-10T08:00:00Z'),
    );
    Web::as($reviewer)->get("/incidents/{$incident->reference}/reports?as_of=2027-01-01T00:00:00Z")->assertSessionHasErrors('as_of');
});

it('shows one Published Report as stored, to a Read-only stakeholder too, and only within its own Incident', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $other = Incidents::create();
    $published = Api::as(Incidents::holding(Role::Reviewer, $incident))->post(Reported::publishPath($incident), [])->assertCreated();
    $reference = Json::string($published, 'reference');
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $incident);

    Web::as($stakeholder)->get("/incidents/{$incident->reference}/reports/{$reference}")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Reports/Show')->where('page.report.reference', $reference)->where('page.report.digest', Json::string($published, 'digest')),
    );
    Web::as($stakeholder)->get("/incidents/{$incident->reference}/reports")->assertOk();
    Web::as(Incidents::holding(Role::Reviewer, $other))->get("/incidents/{$incident->reference}/reports/{$reference}")->assertForbidden();
    Web::as(Incidents::holding(Role::Reviewer, $other))->get("/incidents/{$other->reference}/reports/{$reference}")->assertNotFound();
});
