<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Timelined;

/**
 * @param  array<string, mixed>  $overrides
 */
function observeOn(Api $api, Incident $incident, EvidenceItem $item, array $overrides = []): string
{
    return Json::string($api->post(Observed::path($incident), Observed::body($item, $overrides))->assertCreated(), 'observation.reference');
}

/** The track of the first Observation row of a timeline filtered to one Observation, by reference. */
function trackOf(Api $api, Incident $incident, string $reference): string
{
    $rows = Json::rows($api->get(Timelined::path($incident)), 'data');
    $row = collect($rows)->firstWhere('reference', $reference);
    assert(is_array($row) && is_string($row['track']));

    return $row['track'];
}

it('puts an Observation on the track of its source or Agent default, and lets the Observation override both', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $plain = Observed::evidence($incident, by: $investigator);
    $edr = Observed::evidence($incident, 'edr export', $investigator, ['track' => 'defender']);

    $fromPlain = observeOn($api, $incident, $plain);
    $fromEdr = observeOn($api, $incident, $edr, ['summary' => 'EDR contained the host']);
    $overridden = observeOn($api, $incident, $edr, ['summary' => 'EDR saw the attacker', 'track' => 'attacker']);

    expect(trackOf($api, $incident, $fromPlain))->toBe('attacker')
        ->and(trackOf($api, $incident, $fromEdr))->toBe('defender')
        ->and(trackOf($api, $incident, $overridden))->toBe('attacker');
    expect(Json::column($api->get(Timelined::path($incident, ['track' => 'defender'])), 'reference', 'data'))->toBe([$fromEdr])
        ->and(Json::column($api->get(Timelined::path($incident, ['track' => 'attacker'])), 'reference', 'data'))->toEqualCanonicalizing([$fromPlain, $overridden]);
    $api->post(Observed::path($incident), Observed::body($plain, ['summary' => 'Bad', 'track' => 'sideways']))->assertUnprocessable()->assertJsonStructure(['errors' => ['/track']]);
});

it('puts an Agent\'s Observations on its default track, set by an Administrator', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $item = Observed::evidence($incident, by: $investigator);
    $agent = Agents::create('edr-bot');
    Incidents::grant($agent, $incident, Role::Agent);
    $admin = Api::as(Principal::factory()->create(['is_admin' => true]));

    $admin->patch('/api/v1/agents/'.$agent->id, ['default_track' => 'defender'])->assertOk()->assertJsonPath('default_track', 'defender');
    Api::as($investigator)->patch('/api/v1/agents/'.$agent->id, ['default_track' => 'attacker'])->assertForbidden();

    $asAgent = Agents::api($agent)->inRun(Agents::openRun($agent)->id);
    $made = Json::string($asAgent->idempotent('o1')->post(Observed::path($incident), Observed::body($item, ['summary' => 'Blocked the login']))->assertCreated(), 'observation.reference');
    expect(trackOf(Api::as($investigator), $incident, $made))->toBe('defender');

    $admin->patch('/api/v1/agents/'.$agent->id, ['default_track' => null])->assertOk()->assertJsonPath('default_track', null);
    $later = Json::string($asAgent->idempotent('o2')->post(Observed::path($incident), Observed::body($item, ['summary' => 'Another login']))->assertCreated(), 'observation.reference');
    expect(trackOf(Api::as($investigator), $incident, $later))->toBe('attacker')
        ->and(trackOf(Api::as($investigator), $incident, $made))->toBe('defender');
});
