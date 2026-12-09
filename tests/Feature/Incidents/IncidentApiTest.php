<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;

it('lets an Administrator create a top-level Incident and refuses everyone else before validating', function (): void {
    $admin = Principal::factory()->admin()->create();

    $created = Api::as($admin)->post('/api/v1/incidents', ['title' => 'Phishing wave', 'summary' => 'Started Monday'])->assertCreated();
    expect(Json::string($created, 'reference'))->toMatch('/^INC-\d+$/')
        ->and($created->json('parent_id'))->toBeNull()
        ->and($created->json('roles'))->toBe([])
        ->and(DB::table('audit_log')->where('entity_type', 'incidents')->pluck('action')->all())->toBe(['created']);

    Api::as(Principal::factory()->create())->post('/api/v1/incidents', [])->assertForbidden();
    Api::as($admin)->post('/api/v1/incidents', [])->assertUnprocessable();
});

it('lets an Investigator create sub-incidents at any depth and answers 403 before validating', function (): void {
    $root = Incidents::create('Master');
    $priya = Principal::factory()->create();
    Incidents::grant($priya, $root, Role::Investigator);

    $parent = $root;
    foreach (range(1, 5) as $depth) {
        $response = Api::as($priya)->post("/api/v1/incidents/{$parent->reference}/sub-incidents", ['title' => "Level {$depth}"])->assertCreated();
        expect($response->json('parent_reference'))->toBe($parent->reference)
            ->and($response->json('roles'))->toBe(['investigator']);
        $parent = Incident::query()->findOrFail(Json::string($response, 'id'));
    }

    $outsider = Api::as(Principal::factory()->create());
    $outsider->post("/api/v1/incidents/{$root->reference}/sub-incidents", [])->assertForbidden();
    Api::as($priya)->post("/api/v1/incidents/{$root->reference}/sub-incidents", [])->assertUnprocessable();
});

it('refuses Roles without incident.create and Incidents that do not exist, both as 403', function (): void {
    $root = Incidents::create();

    foreach ([Role::Reviewer, Role::BlueTeamOperator, Role::Agent, Role::ReadOnlyStakeholder] as $role) {
        Api::as(Incidents::holding($role, $root))->post("/api/v1/incidents/{$root->reference}/sub-incidents", ['title' => 'x'])->assertForbidden();
    }
    $admin = Api::as(Principal::factory()->admin()->create());
    $admin->post("/api/v1/incidents/{$root->reference}/sub-incidents", ['title' => 'x'])->assertForbidden();
    $admin->post('/api/v1/incidents/INC-999/sub-incidents', ['title' => 'x'])->assertForbidden();
    $admin->get('/api/v1/incidents/EVD-1')->assertForbidden();
});

it('shows a Role Grant on a parent to every descendant and only to them', function (): void {
    $master = Incidents::create('Master');
    $second = Incidents::create('Second', $master);
    $third = Incidents::create('Third', $second);
    $sibling = Incidents::create('Sibling');
    $priya = Principal::factory()->create();
    Incidents::grant($priya, $second, Role::Investigator);
    Incidents::grant($priya, $second, Role::Reviewer);
    $api = Api::as($priya);

    $api->get("/api/v1/incidents/{$third->reference}")->assertOk()->assertJsonPath('roles', ['investigator', 'reviewer']);
    $api->get("/api/v1/incidents/{$second->id}")->assertOk();
    $api->get("/api/v1/incidents/{$master->reference}")->assertForbidden();
    $api->get("/api/v1/incidents/{$sibling->reference}")->assertForbidden();

    $listed = $api->get('/api/v1/incidents')->assertOk();
    expect(Json::column($listed, 'reference', 'data'))->toBe([$second->reference, $third->reference])
        ->and($listed->json('data.0.capabilities'))->toContain('assertion.review', 'incident.create');
});

it('lets an Administrator see every Incident and ReadOnly stakeholders only their own tree', function (): void {
    $one = Incidents::create();
    $two = Incidents::create();
    $reader = Incidents::holding(Role::ReadOnlyStakeholder, $two);

    expect(Json::column(Api::as(Principal::factory()->admin()->create())->get('/api/v1/incidents'), 'reference', 'data'))->toBe([$one->reference, $two->reference])
        ->and(Json::column(Api::as($reader)->get('/api/v1/incidents'), 'reference', 'data'))->toBe([$two->reference]);
});

it('stops granting at the revoked grant', function (): void {
    $root = Incidents::create();
    $child = Incidents::create('Child', $root);
    $person = Principal::factory()->create();
    $grant = Incidents::grant($person, $root, Role::ReadOnlyStakeholder);
    Api::as($person)->get("/api/v1/incidents/{$child->reference}")->assertOk();

    $grant->tombstone(1, Principal::factory()->admin()->create());

    Api::as($person)->get("/api/v1/incidents/{$child->reference}")->assertForbidden();
});
