<?php

declare(strict_types=1);

use App\Incidents\Capability;
use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;
use Tests\Support\Web;

/** @return array{counts: array<string, int|null>, capabilities: list<string>} the shared `incident` prop as the browser receives it */
function navigationOf(Principal $viewer, string $uri): array
{
    $page = json_decode(json_encode(Web::as($viewer)->get($uri)->assertOk()->viewData('page'), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    assert(is_array($page) && is_array($page['props']) && is_array($page['props']['incident']));
    /** @var array{counts: array<string, int|null>, capabilities: list<string>} $incident */
    $incident = $page['props']['incident'];

    return $incident;
}

it('shares no Incident navigation on global pages', function (string $uri): void {
    config(['broadcasting.default' => 'null']);
    $viewer = Incidents::holding(Role::Investigator, Incidents::create());

    Web::as($viewer)->get($uri)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('incident', null));
})->with(['/', '/incidents', '/account']);

it('shares the Incident and its sections on every Incident page', function (string $suffix): void {
    config(['broadcasting.default' => 'null']);
    $incident = Incidents::create('Payroll intrusion');
    $viewer = Incidents::holding(Role::Investigator, $incident);

    Web::as($viewer)->get("/incidents/{$incident->reference}{$suffix}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incident.reference', $incident->reference)
        ->where('incident.title', 'Payroll intrusion')
        ->where('incident.counts.evidence', 0)
        ->where('incident.counts.assertions', 0)
        ->where('incident.counts.review', 0)
        ->where('incident.counts.investigations', 0)
        ->where('incident.counts.reports', 0));
})->with(['', '/evidence', '/timeline', '/assertions', '/review', '/investigations', '/reports']);

it('counts only what the viewer may open, so a Read-only stakeholder sees Derived Evidence only and no Investigations', function (): void {
    config(['broadcasting.default' => 'null']);
    $incident = Incidents::create();
    $original = Observed::evidence($incident, 'original bytes');
    Observed::evidence($incident, 'redacted bytes', null, ['derived_from' => $original->reference]);
    Observed::evidence(Incidents::create(), 'elsewhere');
    $investigator = navigationOf(Incidents::holding(Role::Investigator, $incident), "/incidents/{$incident->reference}");
    $stakeholder = navigationOf(Incidents::holding(Role::ReadOnlyStakeholder, $incident), "/incidents/{$incident->reference}/evidence");

    expect($investigator['counts']['evidence'])->toBe(2)
        ->and($stakeholder['counts']['evidence'])->toBe(1)
        ->and($stakeholder['counts'])->toHaveKey('investigations', null)
        ->and($stakeholder['capabilities'])->not->toContain(Capability::InvestigationRead->value, Capability::EvidenceRead->value)
        ->and($stakeholder['capabilities'])->toContain(Capability::EvidenceReadDerived->value);
});

it('gives no counts to an Administrator without a Role, who may only view the Incident', function (): void {
    config(['broadcasting.default' => 'null']);
    $incident = Incidents::create();
    Observed::evidence($incident);

    $navigation = navigationOf(Principal::factory()->admin()->create(), "/incidents/{$incident->reference}");

    expect($navigation['counts'])->toBe(['evidence' => null, 'assertions' => null, 'review' => null, 'investigations' => null, 'reports' => null]);
});

it('counts the Assertions the list shows and the review queue as the queue lists it', function (): void {
    config(['broadcasting.default' => 'null']);
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::propose($incident, $api, []);
    [$done, $doneRevision] = Reviewed::propose($incident, $api, []);
    [$gone, $goneRevision] = Reviewed::propose($incident, $api, []);
    $other = Incidents::create();
    Reviewed::propose($other, Api::as(Incidents::holding(Role::Investigator, $other)), []);
    Reviewed::review($reviewer, $incident, $done, $doneRevision)->assertCreated();
    $api->post(Asserted::path($incident, "/{$gone}/withdraw"), ['based_on' => $goneRevision])->assertOk();

    $queue = $api->get("/api/v1/incidents/{$incident->reference}/review-queue")->assertOk();
    $navigation = navigationOf($investigator, "/incidents/{$incident->reference}/review");

    expect($navigation['counts']['review'])->toBe(count(Json::column($queue, 'reference', 'data')))
        ->and($navigation['counts']['review'])->toBe(1)
        ->and($navigation['counts']['assertions'])->toBe(3);
});
