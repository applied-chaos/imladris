<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;

function grantsInvestigator(Incident $incident): Principal
{
    return Incidents::holding(Role::Investigator, $incident);
}

it('lets an Investigator grant every Role but Reviewer, audited', function (Role $role): void {
    $incident = Incidents::create();
    $investigator = grantsInvestigator($incident);
    $sam = Principal::factory()->create(['username' => 'sam']);

    $response = Api::as($investigator)->post("/api/v1/incidents/{$incident->reference}/grants", ['principal' => 'sam', 'role' => $role->value])->assertCreated();

    expect($response->json('role'))->toBe($role->value)
        ->and($response->json('username'))->toBe('sam')
        ->and($response->json('inherited'))->toBeFalse()
        ->and($response->json('granted_by'))->toBe($investigator->username)
        ->and(DB::table('audit_log')->where('entity_type', 'role_grants')->where('entity_id', Json::string($response, 'id'))->pluck('action')->all())->toBe(['created'])
        ->and($sam->id)->toBe(Json::string($response, 'principal_id'));
})->with(array_filter(Role::cases(), static fn (Role $role): bool => $role !== Role::Reviewer));

it('lets only an Administrator grant and revoke Reviewer, including to themselves', function (): void {
    $incident = Incidents::create();
    $investigator = grantsInvestigator($incident);
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    Principal::factory()->create(['username' => 'sam']);
    $uri = "/api/v1/incidents/{$incident->reference}/grants";

    Api::as($investigator)->post($uri, ['principal' => 'sam', 'role' => 'reviewer'])->assertForbidden();
    $granted = Api::as($admin)->post($uri, ['principal' => 'root', 'role' => 'reviewer'])->assertCreated();
    $id = Json::string($granted, 'id');

    Api::as($investigator)->delete("{$uri}/{$id}?version=1")->assertForbidden();
    Api::as($admin)->delete("{$uri}/{$id}?version=1")->assertNoContent();
    expect(DB::table('audit_log')->where('entity_id', $id)->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'deleted']);
});

it('answers 403 before validating without role.grant', function (): void {
    $incident = Incidents::create();
    $uri = "/api/v1/incidents/{$incident->reference}/grants";

    foreach ([Role::Reviewer, Role::BlueTeamOperator, Role::Agent, Role::ReadOnlyStakeholder] as $role) {
        Api::as(Incidents::holding($role, $incident))->post($uri, [])->assertForbidden();
    }
    Api::as(grantsInvestigator($incident))->post($uri, [])->assertUnprocessable();
});

it('lets an Administrator grant any Role without holding any', function (): void {
    $incident = Incidents::create();
    Principal::factory()->create(['username' => 'sam']);

    Api::as(Principal::factory()->admin()->create())->post("/api/v1/incidents/{$incident->reference}/grants", ['principal' => 'sam', 'role' => 'investigator'])->assertCreated();
});

it('validates the grantee, the Role and duplicates', function (): void {
    $incident = Incidents::create();
    $api = Api::as(grantsInvestigator($incident));
    Principal::factory()->create(['username' => 'sam']);
    $uri = "/api/v1/incidents/{$incident->reference}/grants";

    $api->post($uri, ['principal' => 'nobody', 'role' => 'agent'])->assertUnprocessable()->assertJsonValidationErrors('principal');
    $api->post($uri, ['principal' => 'sam', 'role' => 'wizard'])->assertUnprocessable()->assertJsonValidationErrors('role');
    $api->post($uri, ['principal' => 'sam', 'role' => 'agent'])->assertCreated();
    $api->post($uri, ['principal' => 'sam', 'role' => 'agent'])->assertUnprocessable()->assertJsonValidationErrors('role');
});

it('lists own and inherited grants and revokes only on the owning Incident', function (): void {
    $root = Incidents::create('Root');
    $child = Incidents::create('Child', $root);
    $api = Api::as(grantsInvestigator($root));
    $reader = Principal::factory()->create(['username' => 'rita']);
    $inherited = Incidents::grant($reader, $root, Role::ReadOnlyStakeholder);
    $own = Incidents::grant($reader, $child, Role::Agent);

    $page = $api->get("/api/v1/incidents/{$child->reference}/grants")->assertOk();
    $byRole = array_column(Json::rows($page, 'data'), 'inherited', 'role');
    expect($byRole)->toBe(['investigator' => true, 'read_only_stakeholder' => true, 'agent' => false])
        ->and(Json::column($page, 'incident_reference', 'data'))->toBe([$root->reference, $root->reference, $child->reference]);

    $api->delete("/api/v1/incidents/{$child->reference}/grants/{$inherited->id}?version=1")->assertNotFound();
    $api->delete("/api/v1/incidents/{$child->reference}/grants/{$own->id}?version=1")->assertNoContent();
});

it('answers 409 with the current grant when the version is stale', function (): void {
    $incident = Incidents::create();
    $grant = Incidents::grant(Principal::factory()->create(), $incident, Role::Agent);

    $response = Api::as(grantsInvestigator($incident))->delete("/api/v1/incidents/{$incident->reference}/grants/{$grant->id}?version=7")->assertStatus(409);

    expect($response->json('current.id'))->toBe($grant->id)->and($response->json('code'))->toBe('version.stale');
});
