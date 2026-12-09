<?php

declare(strict_types=1);

use App\Incidents\Role;
use Illuminate\Support\Facades\Date;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Reviewed;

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
