<?php

declare(strict_types=1);

use App\Incidents\Role;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;
use Tests\Support\Reviewed;
use Tests\Support\Web;

it('queues unreviewed and stale Assertions per Incident and leaves out reviewed and withdrawn ones', function (): void {
    $incident = Incidents::create();
    $other = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $otherApi = Api::as(Incidents::holding(Role::Investigator, $other));
    [$reviewer] = Reviewed::reviewer($incident);
    [$fresh] = Reviewed::propose($incident, $api, []);
    [$done, $doneRevision] = Reviewed::propose($incident, $api, []);
    [$stale, $staleRevision] = Reviewed::propose($incident, $api, []);
    [$gone, $goneRevision] = Reviewed::propose($incident, $api, []);
    Reviewed::propose($other, $otherApi, []);
    Reviewed::review($reviewer, $incident, $done, $doneRevision)->assertCreated();
    Reviewed::review($reviewer, $incident, $stale, $staleRevision)->assertCreated();
    $api->patch(Asserted::path($incident, "/{$stale}"), Asserted::body(Asserted::host(), ['based_on' => $staleRevision, 'reason' => 'Updated']))->assertOk();
    $api->post(Asserted::path($incident, "/{$gone}/withdraw"), ['based_on' => $goneRevision])->assertOk();

    $queue = $api->get("/api/v1/incidents/{$incident->reference}/review-queue")->assertOk();

    expect(Json::column($queue, 'reference', 'data'))->toBe([$fresh, $stale])
        ->and(Json::column($queue, 'review_status', 'data'))->toBe(['unreviewed', 'stale']);
});

it('filters the Assertion list by Disposition and review status', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$proposed] = Reviewed::propose($incident, $api, []);
    [$accepted, $acceptedRevision] = Reviewed::propose($incident, $api, []);
    [$refuted, $refutedRevision] = Reviewed::propose($incident, $api, []);
    Reviewed::review($reviewer, $incident, $accepted, $acceptedRevision)->assertCreated();
    Reviewed::review($reviewer, $incident, $refuted, $refutedRevision, 'refute')->assertCreated();
    $path = Asserted::path($incident);

    expect(Json::column($api->get("{$path}?disposition=accepted")->assertOk(), 'reference', 'data'))->toBe([$accepted])
        ->and(Json::column($api->get("{$path}?disposition=refuted")->assertOk(), 'reference', 'data'))->toBe([$refuted])
        ->and(Json::column($api->get("{$path}?review_status=unreviewed")->assertOk(), 'reference', 'data'))->toBe([$proposed])
        ->and(Json::column($api->get("{$path}?review_status=reviewed&disposition=accepted")->assertOk(), 'reference', 'data'))->toBe([$accepted]);
    $api->get("{$path}?disposition=bogus")->assertUnprocessable();
});

it('lets read-only roles see the queue but nobody outside the Incident', function (): void {
    $incident = Incidents::create();
    $queue = "/api/v1/incidents/{$incident->reference}/review-queue";

    Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get($queue)->assertOk();
    Api::as(Incidents::holding(Role::Investigator, Incidents::create()))->get($queue)->assertForbidden();
    Date::setTestNow();
});

it('renders the review queue page with stale Assertions first and the Reviewer capability', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer, $person] = Reviewed::reviewer($incident);
    [$fresh] = Reviewed::propose($incident, $api, []);
    [$stale, $staleRevision] = Reviewed::propose($incident, $api, []);
    [$done, $doneRevision] = Reviewed::propose($incident, $api, []);
    Reviewed::review($reviewer, $incident, $stale, $staleRevision)->assertCreated();
    Reviewed::review($reviewer, $incident, $done, $doneRevision)->assertCreated();
    $api->patch(Asserted::path($incident, "/{$stale}"), Asserted::body(Asserted::host(), ['based_on' => $staleRevision, 'reason' => 'Updated']))->assertOk();

    Web::as($person)->get("/incidents/{$incident->reference}/review")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Assertions/ReviewQueue')->has('queue.items', 2)
            ->where('queue.items.0.reference', $stale)->where('queue.items.1.reference', $fresh)->where('queue.truncated', false)
            ->where('queue.incident.capabilities', fn (mixed $caps): bool => is_iterable($caps) && in_array('assertion.review', [...$caps], true)),
    );
});

it('shows Disposition, review status and Independent Support on Assertions in a Briefing', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $host = Asserted::host($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($host))->assertCreated();
    $base = Investigated::of($incident, $created);
    [$reference, $revision] = Reviewed::propose($incident, $api, [Asserted::supports(Asserted::observation($incident, $investigator))]);
    $api->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $reference])->assertCreated();
    Reviewed::review($reviewer, $incident, $reference, $revision, 'dispute')->assertCreated();

    $briefing = $api->get("{$base}/briefing")->assertOk();

    expect($briefing->json('assertions.0.disposition'))->toBe('disputed')
        ->and($briefing->json('assertions.0.review_status'))->toBe('reviewed')
        ->and($briefing->json('assertions.0.review.decision'))->toBe('dispute')
        ->and($briefing->json('assertions.0.independent_support.evidence_objects'))->toBe(1);
});
