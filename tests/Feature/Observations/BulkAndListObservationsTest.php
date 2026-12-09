<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Observations\Observation;
use Illuminate\Testing\TestResponse;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;

it('stores each bulk item on its own and reports created, duplicate and error in order', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $good = Observed::body($item);
    $other = Observed::body($item, ['event' => Observed::authentication('root')]);
    $bad = Observed::body($item, ['event' => ['class_uid' => 3002]]);

    $first = $api->post(Observed::path($incident, '/bulk'), ['items' => [$good, $bad, $other]])->assertOk();
    expect(Json::column($first, 'status', 'results'))->toBe(['created', 'error', 'created'])
        ->and($first->json('created'))->toBe(2)->and($first->json('failed'))->toBe(1)
        ->and($first->json('results.1.errors'))->toHaveKey('/event/metadata')
        ->and($first->json('results.1.observation'))->toBeNull();

    $retry = Api::as(Incidents::holding(Role::Investigator, $incident))->post(Observed::path($incident, '/bulk'), ['items' => [$good, $bad, $other, Observed::body($item, ['event' => Observed::authentication('admin')])]])->assertOk();
    expect(Json::column($retry, 'status', 'results'))->toBe(['duplicate', 'error', 'duplicate', 'created'])
        ->and($retry->json('results.0.observation.id'))->toBe($first->json('results.0.observation.id'))
        ->and($retry->json('results.2.observation.id'))->toBe($first->json('results.2.observation.id'))
        ->and(Observation::query()->count())->toBe(3);
});

it('refuses an empty, oversize or malformed bulk body', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $api->post(Observed::path($incident, '/bulk'), ['items' => []])->assertUnprocessable();
    $api->post(Observed::path($incident, '/bulk'), ['items' => array_fill(0, 501, [])])->assertUnprocessable();
    $api->post(Observed::path($incident, '/bulk'), ['items' => ['not an object']])->assertOk()->assertJsonPath('results.0.status', 'error');
});

it('lists an Incident\'s Observations without their content and filters by Evidence, Entity and class', function (): void {
    $incident = Incidents::create();
    $one = Observed::evidence($incident);
    $two = Observed::evidence($incident, "other\n");
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);
    $api->post(Observed::path($incident), Observed::body($one, ['entities' => [['entity' => $web->reference]]]))->assertCreated();
    $api->post(Observed::path($incident), Observed::body($two, ['event' => Observed::authentication('root')]))->assertCreated();
    $api->post(Observed::path($incident), Observed::body($two, ['kind' => 'other', 'event' => null, 'summary' => 'Door log']))->assertCreated();

    $all = $api->get(Observed::path($incident))->assertOk();
    expect($all->json('data'))->toHaveCount(3)->and($all->json('data.0.event'))->toBeNull()->and($all->json('data.0.source_fields'))->toBeNull();
    expect(Json::rows($api->get(Observed::path($incident, "?evidence={$two->reference}")), 'data'))->toHaveCount(2)
        ->and(Json::rows($api->get(Observed::path($incident, "?entity={$web->reference}")), 'data'))->toHaveCount(1)
        ->and(Json::rows($api->get(Observed::path($incident, '?class_uid=3002')), 'data'))->toHaveCount(2)
        ->and(Json::rows($api->get(Observed::path($incident, '?evidence=EVD-99999')), 'data'))->toHaveCount(0);

    $page = $api->get(Observed::path($incident, '?limit=2'))->assertOk();
    expect($page->json('data'))->toHaveCount(2)->and($page->json('next_cursor'))->not->toBeNull();
});

it('lists Observations about an Entity, including those linked to Entities merged into it, across readable Incidents only', function (): void {
    $mine = Incidents::create();
    $theirs = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $mine);
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);
    $api = Api::as($investigator);
    $api->post(Observed::path($mine), Observed::body(Observed::evidence($mine), ['entities' => [['entity' => $web->reference]]]))->assertCreated();
    Api::as(Incidents::holding(Role::Investigator, $theirs))->post(Observed::path($theirs), Observed::body(Observed::evidence($theirs), ['entities' => [['entity' => $web->reference]]]))->assertCreated();

    $seen = $api->get("/api/v1/entities/{$web->reference}/observations")->assertOk();
    expect($seen->json('data'))->toHaveCount(1)->and($seen->json('data.0.incident_id'))->toBe($mine->id);
});

it('hides what the caller may not see: other Incidents, Incidents without observation.read, Restricted content', function (): void {
    $incident = Incidents::create();
    $restricted = Observed::evidence($incident, "secret\n", null, ['sensitivity' => 'restricted']);
    $plain = Observed::evidence($incident, "plain\n");
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $investigator->post(Observed::path($incident), Observed::body($restricted))->assertCreated();
    $shown = $investigator->post(Observed::path($incident), Observed::body($plain, ['event' => Observed::authentication('root')]))->assertCreated();

    $reviewer = Api::as(Incidents::holding(Role::Reviewer, $incident));
    $stranger = Api::as(Incidents::holding(Role::Investigator, Incidents::create()));
    $readOnly = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));

    $operator = Api::as(Incidents::holding(Role::BlueTeamOperator, $incident));
    $seen = $operator->get(Observed::path($incident))->assertOk();
    $withheld = fn (TestResponse $r): array => array_map(static fn (array $row): mixed => $row['content_withheld'], Json::rows($r, 'data'));
    $restrictedRef = Json::column($seen, 'reference', 'data')[0];
    expect($withheld($seen))->toBe([true, false]);
    $operator->get(Observed::path($incident, '/'.$restrictedRef))->assertOk()->assertJsonPath('event', null)->assertJsonPath('source_fields', null);
    expect($withheld($reviewer->get(Observed::path($incident))))->toBe([false, false]);
    $reviewer->get(Observed::path($incident, '/'.$restrictedRef))->assertOk()->assertJsonPath('event.user.name', 'deploy');
    $stranger->get(Observed::path($incident))->assertForbidden();
    $readOnly->get(Observed::path($incident))->assertForbidden();
    $readOnly->get(Observed::path($incident, '/'.Json::string($shown, 'observation.id')))->assertForbidden();
});

it('lets an Agent submit inside an open Run, which is recorded, and refuses it without one', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);

    Agents::api($agent)->idempotent('a')->post(Observed::path($incident), Observed::body($item))->assertUnprocessable()->assertJsonPath('code', 'run.required');
    $created = Agents::api($agent)->inRun($run->id)->idempotent('b')->post(Observed::path($incident), Observed::body($item))->assertCreated();

    expect(Observation::query()->findOrFail(Json::string($created, 'observation.id'))->agent_run_id)->toBe($run->id);
});
