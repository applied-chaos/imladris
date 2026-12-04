<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

const CITED_EV = '/api/incidents/INC-0001/evidence/EV-001';

/** EV-001 cited by an Analyst's Finding and by an Agent's (proposed) one. */
function citedByScene(): ObservationScene
{
    $scene = ObservationScene::make();
    ObservationScene::evidence();
    $scene->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Initial access', 'citations' => [['target' => 'EV-001', 'stance' => 'supports', 'locator' => 'lines 2211 to 2240', 'summary' => 'Initial access']]])->assertCreated();
    $scene->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Staging', 'citations' => [['target' => 'EV-001', 'stance' => 'refutes']]])->assertCreated();

    return $scene;
}

it('lists the live claims citing an item with kind, stance, review state, locator and summary', function (): void {
    $scene = citedByScene();

    $scene->viewer->get(CITED_EV.'/cited-by')->assertOk()->assertExactJson(['citations' => [
        ['code' => 'FD-001', 'kind' => 'finding', 'stance' => 'supports', 'review_state' => 'accepted', 'locator' => 'lines 2211 to 2240', 'summary' => 'Initial access'],
        ['code' => 'FD-002', 'kind' => 'finding', 'stance' => 'refutes', 'review_state' => 'proposed', 'locator' => '', 'summary' => 'Staging'],
    ]]);
});

it('leaves out withdrawn Citations and tombstoned claims', function (): void {
    $scene = citedByScene();
    $version = Json::int($scene->viewer->get('/api/incidents/INC-0001/findings/FD-002'), 'version');
    $scene->analyst->delete("/api/incidents/INC-0001/findings/FD-002?version={$version}")->assertNoContent();

    expect($scene->viewer->get(CITED_EV.'/cited-by')->json('citations.*.code'))->toBe(['FD-001']);
});

it('hides it from non-members and answers 403 for Restricted Evidence to members who are not named', function (): void {
    $scene = citedByScene();

    $scene->outsider->get(CITED_EV.'/cited-by')->assertNotFound();
    $scene->lead->put(CITED_EV.'/restriction', ['named_members' => ['analyst']])->assertOk();
    $scene->viewer->get(CITED_EV.'/cited-by')->assertForbidden();
    $scene->analyst->get(CITED_EV.'/cited-by')->assertOk()->assertJsonCount(2, 'citations');
});

it('carries the same list on the Evidence page, empty for a reader who may not read it', function (): void {
    $scene = citedByScene();

    Web::asNamed('viewer')->get('/incidents/INC-0001/evidence/EV-001')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.cited_by.citations', 2)->where('page.cited_by.citations.0.code', 'FD-001'));
    $scene->lead->put(CITED_EV.'/restriction', ['named_members' => ['analyst']])->assertOk();
    Web::asNamed('viewer')->get('/incidents/INC-0001/evidence/EV-001')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('page.cited_by.citations', 0));
});
