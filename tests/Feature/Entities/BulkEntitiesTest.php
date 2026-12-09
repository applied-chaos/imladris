<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;

/**
 * @return list<array<string, mixed>>
 */
function inventory(int $from, int $to): array
{
    return array_map(
        static fn (int $n): array => Estate::body(sprintf('SRV-%03d', $n), [Estate::host(sprintf('srv-%03d', $n)), Estate::host(sprintf('10.1.%d.%d', intdiv($n, 250), $n % 250), null, null, 'ip')]),
        range($from, $to),
    );
}

it('imports 250 servers in batches and adds nothing when run again', function (): void {
    $investigator = Estate::person();
    $batches = [inventory(1, 200), inventory(201, 250)];

    foreach ($batches as $items) {
        $response = Api::as($investigator)->post('/api/v1/entities/bulk', ['items' => $items, 'reason' => 'Estate inventory'])->assertOk();
        expect($response->json('created'))->toBe(count($items))->and($response->json('failed'))->toBe(0);
    }
    expect(DB::table('entities')->count())->toBe(250);

    foreach ($batches as $items) {
        $again = Api::as($investigator)->post('/api/v1/entities/bulk', ['items' => $items])->assertOk();
        expect($again->json('created'))->toBe(0)->and($again->json('existing'))->toBe(count($items))->and($again->json('results.0.status'))->toBe('existing');
    }
    expect(DB::table('entities')->count())->toBe(250)
        ->and(DB::table('entity_revisions')->count())->toBe(250)
        ->and(DB::table('entity_revisions')->where('reason', 'Estate inventory')->count())->toBe(250);
});

it('replays a batch with the same Idempotency-Key', function (): void {
    $investigator = Estate::person();
    $api = Api::as($investigator)->idempotent('batch-1');

    $first = $api->post('/api/v1/entities/bulk', ['items' => inventory(1, 3)])->assertOk();
    $second = $api->post('/api/v1/entities/bulk', ['items' => inventory(1, 3)])->assertOk();

    expect($second->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and($second->json())->toBe($first->json())
        ->and(DB::table('entities')->count())->toBe(3);
});

it('reports each item on its own: created, existing, clash and invalid', function (): void {
    $investigator = Estate::person();
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    $response = Api::as($investigator)->post('/api/v1/entities/bulk', ['items' => [
        Estate::body('WEB-03', [Estate::host('web-03')]),
        Estate::body('Impostor', [Estate::host('web-03', '2026-01-01T00:00:00Z'), Estate::host('imp')]),
        Estate::body('New', [Estate::host('new-01')]),
        Estate::body('Broken', [Estate::host('x', null, null, 'ip')]),
        Estate::body('New again', [Estate::host('new-01')]),
    ]])->assertOk();

    expect(array_column(Json::rows($response, 'results'), 'status'))->toBe(['existing', 'clash', 'created', 'invalid', 'existing'])
        ->and($response->json('results.0.entity.id'))->toBe($web->id)
        ->and($response->json('results.1.matches.0.entity.id'))->toBe($web->id)
        ->and($response->json('results.3.errors'))->toHaveKey('identifiers.0.value')
        ->and($response->json('results.4.entity.id'))->toBe($response->json('results.2.entity.id'))
        ->and([$response->json('created'), $response->json('existing'), $response->json('failed')])->toBe([1, 2, 2])
        ->and(DB::table('entities')->count())->toBe(2);
});

it('treats a partial match of an existing Entity as a clash, never as a merge', function (): void {
    $investigator = Estate::person();
    Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    $response = Api::as($investigator)->post('/api/v1/entities/bulk', ['items' => [Estate::body('WEB-03', [Estate::host('web-03'), Estate::host('web-03.corp', null, null, 'fqdn')])]])->assertOk();

    expect($response->json('results.0.status'))->toBe('clash')->and(DB::table('entity_identifiers')->count())->toBe(1);
});

it('limits a batch to 200 items and lets an Agent import in a Run', function (): void {
    Api::as(Estate::person())->post('/api/v1/entities/bulk', ['items' => inventory(1, 201)])->assertUnprocessable()->assertJsonValidationErrors(['items']);
    Api::as(Estate::person())->post('/api/v1/entities/bulk', ['items' => []])->assertUnprocessable();

    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);
    $response = Agents::api($agent)->inRun(Agents::openRun($agent)->id)->idempotent('b')->post('/api/v1/entities/bulk', ['items' => inventory(1, 2)])->assertOk();

    expect($response->json('created'))->toBe(2)
        ->and(DB::table('entity_revisions')->whereNotNull('agent_run_id')->count())->toBe(2);
});
