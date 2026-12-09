<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Observations\Observation;
use App\Observations\Retraction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;

function retractPath(string $reference, Incident $incident): string
{
    return Observed::path($incident, "/{$reference}/retraction");
}

function submitted(Incident $incident, EvidenceItem $item, Api $api, string $user = 'deploy'): Observation
{
    $id = Json::string($api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication($user)]))->assertCreated(), 'observation.id');

    return Observation::query()->findOrFail($id);
}

it('retracts an Observation with a reason, keeps the row and shows the retraction', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $wrong = submitted($incident, $item, $api);
    $right = submitted($incident, $item, $api, 'root');

    $response = $api->post(retractPath($wrong->reference, $incident), ['reason' => 'timezone misread', 'replaced_by' => $right->reference])->assertCreated();

    expect($response->json('reason'))->toBe('timezone misread')
        ->and($response->json('replaced_by'))->toBe($right->reference)
        ->and(Observation::query()->whereKey($wrong->id)->exists())->toBeTrue()
        ->and(Retraction::query()->count())->toBe(1);
    $shown = $api->get(Observed::path($incident, '/'.$wrong->reference))->assertOk();
    expect($shown->json('retraction.reason'))->toBe('timezone misread')->and($shown->json('retraction.replaced_by'))->toBe($right->reference);
    expect($api->get(Observed::path($incident, '/'.$right->reference))->json('retraction'))->toBeNull();
    expect(DB::table('audit_log')->where('entity_type', 'observation_retractions')->where('action', 'created')->count())->toBe(1);
    $row = $wrong->fresh();
    expect($row?->summary)->toBe($wrong->summary);
});

it('needs a reason and a valid replacement', function (): void {
    $incident = Incidents::create();
    $other = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $one = submitted($incident, $item, $api);
    $two = submitted($incident, $item, $api, 'root');
    $elsewhere = Observation::query()->create([
        ...$one->only(['kind', 'class_uid', 'ocsf_version', 'source_fields', 'imported_at', 'method', 'tool', 'submitted_by']),
        'incident_id' => $other->id, 'fingerprint' => str_repeat('a', 64),
    ]);

    $api->post(retractPath($one->reference, $incident), [])->assertUnprocessable()->assertJsonPath('errors.reason.0', fn ($m) => is_string($m));
    $api->post(retractPath($one->reference, $incident), ['reason' => '   '])->assertUnprocessable();
    $api->post(retractPath($one->reference, $incident), ['reason' => 'x', 'replaced_by' => $one->reference])->assertUnprocessable();
    $api->post(retractPath($one->reference, $incident), ['reason' => 'x', 'replaced_by' => 'OBS-99999'])->assertUnprocessable();
    $api->post(retractPath($one->reference, $incident), ['reason' => 'x', 'replaced_by' => $elsewhere->reference])->assertUnprocessable();
    $api->post(retractPath('OBS-99999', $incident), ['reason' => 'x'])->assertNotFound();

    $api->post(retractPath($two->reference, $incident), ['reason' => 'dup'])->assertCreated();
    $api->post(retractPath($one->reference, $incident), ['reason' => 'x', 'replaced_by' => $two->reference])->assertUnprocessable();
    expect(Retraction::query()->count())->toBe(1);
});

it('answers a repeated identical retraction with the stored one and refuses a different one', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $wrong = submitted($incident, $item, $api);

    $first = $api->post(retractPath($wrong->reference, $incident), ['reason' => 'misread'])->assertCreated();
    $again = $api->post(retractPath($wrong->reference, $incident), ['reason' => 'misread'])->assertOk();
    expect($again->json('id'))->toBe($first->json('id'));
    $api->post(retractPath($wrong->reference, $incident), ['reason' => 'something else'])->assertConflict()->assertJsonPath('code', 'observation.already_retracted');
    expect(Retraction::query()->count())->toBe(1);
});

it('still treats a retracted Observation as stored when the same content is submitted again', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $wrong = submitted($incident, $item, $api);
    $api->post(retractPath($wrong->reference, $incident), ['reason' => 'misread'])->assertCreated();

    $again = $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('deploy')]))->assertOk();

    expect($again->json('status'))->toBe('duplicate')->and($again->json('observation.id'))->toBe($wrong->id)
        ->and($again->json('observation.retraction.reason'))->toBe('misread')
        ->and(Observation::query()->count())->toBe(1);
});

it('lists a retracted Observation with its retraction', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $wrong = submitted($incident, $item, $api);
    $api->post(retractPath($wrong->reference, $incident), ['reason' => 'misread'])->assertCreated();

    expect(Json::rows($api->get(Observed::path($incident)), 'data')[0]['retraction'] ?? null)->toBeArray();
});

it('keeps retractions immutable in the database', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $wrong = submitted($incident, $item, $api);
    $api->post(retractPath($wrong->reference, $incident), ['reason' => 'misread'])->assertCreated();

    expect(fn () => DB::table('observation_retractions')->update(['reason' => 'changed']))->toThrow(QueryException::class);
    expect(fn () => DB::table('observation_retractions')->delete())->toThrow(QueryException::class);
});

it('lets only an Investigator retract', function (Role $role, int $status): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $wrong = submitted($incident, $item, Api::as(Incidents::holding(Role::Investigator, $incident)));

    Api::as(Incidents::holding($role, $incident))->post(retractPath($wrong->reference, $incident), [])->assertStatus($status);
})->with([
    'investigator reaches validation' => [Role::Investigator, 422],
    'reviewer' => [Role::Reviewer, 403],
    'agent' => [Role::Agent, 403],
    'stakeholder' => [Role::ReadOnlyStakeholder, 403],
]);
