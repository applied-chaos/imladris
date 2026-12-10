<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Observation;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Searched;
use Tests\Support\SearchWorld;

it('never returns records of an Incident the caller holds no Role on, by text, reference, UUID, filter or Entity', function (): void {
    $f = SearchWorld::build();
    $stranger = Incidents::holding(Role::Investigator, $f->a);
    $api = Api::as($stranger);
    $bId = Observation::query()->where('incident_id', $f->b->id)->firstOrFail()->id;

    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path($q))->assertOk());
    $every = [$f->bObservation, $f->bAssertion, $f->bAction, $f->bEvidence, $f->b->reference];

    foreach ([['q' => 'zebra'], ['q' => 'zebra', 'incident' => $f->b->reference], ['q' => $f->bObservation], ['q' => $bId], ['q' => $f->bEvidence], ['q' => $f->b->reference], ['entity' => $f->host->reference], ['incident' => $f->b->reference, 'kind' => 'action']] as $query) {
        expect($refs($query))->not->toContain(...$every);
    }
    $page = $api->get(Searched::path(['q' => 'zebra']))->assertOk();
    expect(Searched::references($page))->toContain($f->aObservation, $f->aAssertion)
        ->and($api->get(Searched::path(['q' => 'zebra', 'incident' => $f->b->reference]))->json())->toBe(['data' => [], 'next_cursor' => null]);
});

it('returns nothing from an Incident B to a caller who sees B only as a sub-Incident parent chain they were not granted', function (): void {
    $f = SearchWorld::build();
    $child = Incidents::create('Child of B', $f->b);
    $inChild = Searched::observation($child, $f->owner, 'Zebra inside the child');
    $viewer = Incidents::holding(Role::Investigator, $f->a);

    expect(Searched::references(Api::as($viewer)->get(Searched::path(['q' => 'zebra']))))->not->toContain($inChild);
    $parentGrant = Incidents::holding(Role::Investigator, $f->b);
    expect(Searched::references(Api::as($parentGrant)->get(Searched::path(['q' => 'zebra']))))->toContain($inChild, $f->bObservation);
});

it('withholds Restricted content from text matches, but a reference lookup shows the Observation withheld', function (): void {
    $f = SearchWorld::build();
    $operator = Incidents::holding(Role::BlueTeamOperator, $f->a);
    $agent = Agents::create();
    Incidents::grant($agent, $f->a, Role::Agent);

    foreach ([Api::as($operator), Agents::api($agent, 'agent:read')] as $api) {
        $refs = static fn (array $q): array => Searched::references($api->get(Searched::path($q))->assertOk());

        expect($refs(['q' => 'zebra']))->not->toContain($f->restricted)
            ->and($refs(['q' => 'quokka-svc']))->toBe([])
            ->and($refs(['q' => '192.0.2.77']))->toBe([])
            ->and($refs(['q' => 'okapi-token']))->toBe([])
            ->and($refs(['q' => 'secret']))->not->toContain($f->restricted)
            ->and($refs(['q' => 'secret zebra', 'kind' => 'observation']))->toBe([]);

        $hit = Json::row($api->get(Searched::path(['q' => $f->restricted]))->assertOk(), 'data.0');
        expect($hit['reference'])->toBe($f->restricted)
            ->and($hit['content_withheld'])->toBeTrue()
            ->and($hit['title'])->toBeNull();
        $body = (string) $api->get(Searched::path(['q' => $f->restricted]))->getContent();
        expect($body)->not->toContain('secret')->and($body)->not->toContain('quokka')->and($body)->not->toContain('okapi');
    }
});

it('withholds the path of a Restricted Evidence Item from a reference lookup by a caller who may not read it', function (): void {
    $f = SearchWorld::build();
    $operator = Incidents::holding(Role::BlueTeamOperator, $f->a);

    $hit = Json::row(Api::as($operator)->get(Searched::path(['q' => $f->restrictedEvidence]))->assertOk(), 'data.0');
    expect($hit['reference'])->toBe($f->restrictedEvidence)->and($hit['title'])->toBeNull();
    $hit = Json::row(Api::as($f->owner)->get(Searched::path(['q' => $f->restrictedEvidence]))->assertOk(), 'data.0');
    expect($hit['title'])->toBe('/restricted-zebra.log');
});

it('shows Restricted content to a caller who may read it', function (): void {
    $f = SearchWorld::build();
    $api = Api::as($f->owner);
    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path($q))->assertOk());

    expect($refs(['q' => 'quokka-svc']))->toBe([$f->restricted])
        ->and($refs(['q' => 'okapi-token']))->toBe([$f->restricted])
        ->and($refs(['q' => 'zebra']))->toContain($f->restricted);
    $hit = Json::row($api->get(Searched::path(['q' => $f->restricted])), 'data.0');
    expect($hit['title'])->toBe('Zebra secret summary')->and($hit['content_withheld'])->toBeFalse();
});

it('pages and flags truncation from what the caller can read alone, never from a Restricted Observation they cannot', function (): void {
    $f = SearchWorld::build();
    $operator = Incidents::holding(Role::BlueTeamOperator, $f->a);
    $evidence = $f->zebraEvidenceOfA();
    $all = [];
    $cursor = null;
    do {
        $page = Api::as($operator)->get(Searched::path(['q' => 'zebra', 'limit' => 1, ...($cursor === null ? [] : ['cursor' => $cursor])]))->assertOk();
        array_push($all, ...Searched::references($page));
        $cursor = $page->json('next_cursor');
    } while ($cursor !== null);

    expect($all)->toEqualCanonicalizing([$f->aObservation, $f->aAssertion, ...$evidence]);
});

it('shows a Read-only stakeholder Assertions and Derived Evidence only', function (): void {
    $f = SearchWorld::build();
    $standard = Observed::evidence($f->a, 'standard source', $f->owner, ['original_path' => '/standard-source.txt'])->reference;
    $derived = Observed::evidence($f->a, 'derived bytes', $f->owner, ['derived_from' => $standard, 'original_path' => '/derived-zebra.txt'])->reference;
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $f->a);
    $refs = static fn (array $q): array => Searched::references(Api::as($stakeholder)->get(Searched::path($q))->assertOk());

    expect($refs(['q' => 'zebra']))->toEqualCanonicalizing([$f->aAssertion, $derived])
        ->and($refs(['q' => $f->aObservation]))->toBe([])
        ->and($refs(['q' => $f->restrictedEvidence]))->toBe([])
        ->and($refs(['q' => $f->restricted]))->toBe([])
        ->and($refs(['entity' => $f->host->reference]))->toBe([$f->aAssertion]);
});

it('gives an Administrator with no Role only Incidents and Entities, not investigation records', function (): void {
    $f = SearchWorld::build();
    $admin = Principal::factory()->create(['is_admin' => true]);
    $refs = static fn (array $q): array => Searched::references(Api::as($admin)->get(Searched::path($q))->assertOk());

    expect($refs(['q' => 'zebra']))->toBe([])
        ->and($refs(['q' => $f->aObservation]))->toBe([])
        ->and($refs(['q' => $f->a->reference]))->toBe([$f->a->reference]);
});

it('does not match the path of a Restricted Evidence Item for a caller who cannot read Restricted bytes', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $item = Observed::evidence($incident, "payroll\n", $investigator, ['original_path' => '/home/ceo/wombat-salaries.xlsx', 'sensitivity' => 'restricted']);
    $operator = Incidents::holding(Role::BlueTeamOperator, $incident);

    expect(Searched::references(Api::as($operator)->get(Searched::path(['q' => 'wombat']))->assertOk()))->toBe([])
        ->and(Searched::references(Api::as($investigator)->get(Searched::path(['q' => 'wombat']))->assertOk()))->toBe([$item->reference]);
});
