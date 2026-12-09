<?php

declare(strict_types=1);

use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Observed;
use Tests\Support\Timelined;
use Tests\Support\Web;

it('opens the timeline page with placed items, items of unknown time and the filters in force', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $host = Asserted::host($investigator);
    Api::as($investigator)->post(Observed::path($incident), Observed::body(Observed::evidence($incident, by: $investigator)))->assertCreated();
    Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:20:00Z', '2026-10-14T02:30:00Z', ['type' => 'exfiltration']);
    Timelined::action($incident, $investigator, $host, null, null);

    Web::as($investigator)->get("/incidents/{$incident->reference}/timeline")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Timeline/Show')
            ->where('timeline.incident.reference', $incident->reference)
            ->has('timeline.timeline.data', 2)->where('timeline.timeline.data.1.track', 'exfiltration')
            ->has('timeline.timeline.unknown', 1)->where('timeline.timeline.unknown.0.kind', 'action')
            ->where('timeline.filters.track', null),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/timeline?track=exfiltration&from=2026-10-14T02:00:00Z&entity={$host->reference}")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('timeline.timeline.data', 1)->where('timeline.filters.track', 'exfiltration')->where('timeline.filters.entity', $host->reference)->where('timeline.filters.from', '2026-10-14T02:00:00Z'),
    );
    Web::as($investigator)->get("/incidents/{$incident->reference}/timeline?track=nonsense")->assertSessionHasErrors('track');
});

it('keeps the timeline page to people who hold timeline.read on the Incident', function (): void {
    $incident = Incidents::create();
    $outsider = Incidents::holding(Role::Investigator, Incidents::create());

    Web::as($outsider)->get("/incidents/{$incident->reference}/timeline")->assertForbidden();
    Web::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get("/incidents/{$incident->reference}/timeline")->assertOk();
});
