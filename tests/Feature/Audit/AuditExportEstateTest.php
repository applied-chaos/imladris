<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Models\Principal;
use App\Support\Scalar;
use App\Vulnerabilities\Vulnerability;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Vulnerable;

/** @return list<string> `type:action` of every export row about the given estate or principal ids */
function exportedAbout(Api $admin, string $incident, string $type, string ...$ids): array
{
    $rows = Json::rows($admin->get("/api/v1/incidents/{$incident}/audit-export?limit=200")->assertOk(), 'data');

    return array_values(array_map(
        static fn (array $row): string => Scalar::string($row['entity_type']).':'.Scalar::string($row['action']),
        array_filter($rows, static fn (array $row): bool => $row['entity_type'] === $type && in_array($row['entity_id'], $ids, true)),
    ));
}

it('exports Agent creation and token issue and revoke for Agents that hold a Role on the Incident, and for no other Agent', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create('Phishing', author: $admin);
    $api = Api::as($admin);
    $mine = Json::string($api->post('/api/v1/agents', ['username' => 'triage-bot', 'display_name' => 'Triage'])->assertCreated(), 'id');
    $stranger = Json::string($api->post('/api/v1/agents', ['username' => 'other-bot', 'display_name' => 'Other'])->assertCreated(), 'id');
    Incidents::grant(Principal::query()->findOrFail($mine), $incident, Role::Agent, $admin);
    $token = Json::string($api->post("/api/v1/agents/{$mine}/tokens", ['name' => 'laptop', 'scopes' => ['agent:write']])->assertCreated(), 'details.id');
    $api->delete("/api/v1/agents/{$mine}/tokens/{$token}")->assertNoContent();
    $api->post("/api/v1/agents/{$stranger}/tokens", ['name' => 'x', 'scopes' => ['agent:read']])->assertCreated();

    expect(exportedAbout($api, $incident->reference, 'principals', $mine))->toBe(['principals:created', 'principals:token_issued', 'principals:token_revoked'])
        ->and(exportedAbout($api, $incident->reference, 'principals', $stranger))->toBe([]);
});

it('exports the Revisions of Entities and Vulnerabilities the Incident touches, merges included, and no others', function (): void {
    $admin = Principal::factory()->admin()->create();
    $investigator = Estate::person();
    $incident = Incidents::create('Phishing', author: $admin);
    Incidents::grant($investigator, $incident, Role::Investigator, $admin);
    $api = Api::as($investigator);
    $item = Observed::evidence($incident, by: $investigator);
    $kept = Estate::register('DB-02', Estate::identifier(IdentifierNamespace::Hostname, 'db02'), $investigator);
    $absorbed = Estate::register('DB-02 (cloud)', Estate::identifier(IdentifierNamespace::AwsInstanceId, 'i-0abc'), $investigator);
    $untouched = Estate::register('MAIL-01', Estate::identifier(IdentifierNamespace::Hostname, 'mail01'), $investigator);
    $api->post(Observed::path($incident), Observed::body($item, ['entities' => [['entity' => $absorbed->reference, 'role' => 'target']]]))->assertCreated();
    $api->post("/api/v1/entities/{$absorbed->reference}/merge", ['into' => $kept->reference, 'based_on' => $absorbed->current_revision_id, 'reason' => 'Same machine'])->assertOk();
    $linked = Vulnerable::register($api, 'CVE-2024-3094');
    Vulnerable::register($api, 'CVE-2024-0001');
    Vulnerable::instance($incident, $api, $linked, $kept);
    $admin = Api::as($admin);

    expect(exportedAbout($admin, $incident->reference, 'entities', $absorbed->id))->toBe(['entities:created', 'entities:updated'])
        ->and(exportedAbout($admin, $incident->reference, 'entities', $kept->id))->toBe(['entities:created'])
        ->and(exportedAbout($admin, $incident->reference, 'entities', $untouched->id))->toBe([])
        ->and(exportedAbout($admin, $incident->reference, 'vulnerabilities', ...array_map(Scalar::string(...), Vulnerability::query()->pluck('id')->all())))->toBe(['vulnerabilities:created']);
});
