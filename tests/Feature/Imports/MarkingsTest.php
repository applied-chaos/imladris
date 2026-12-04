<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/**
 * @param  array<string, mixed>  $extra
 * @return TestResponse<Response>
 */
function markedHost(ObservationScene $s, array $extra, string $as = 'analyst'): TestResponse
{
    $who = match ($as) {
        'lead' => $s->lead,
        'agent' => $s->agent,
        default => $s->analyst,
    };

    return Bundles::push($who, Bundles::make([Bundles::host('h1', 'fs-01', $extra)]));
}

it('stores no marking when a record carries none, so it follows the Incident default', function (): void {
    $s = ObservationScene::make();

    markedHost($s, [])->assertCreated();

    $row = DB::table('observations')->first();
    expect($row?->tlp)->toBeNull()->and($row?->pap)->toBeNull();
});

it('lets an Analyst set markings as strict as or stricter than the default', function (): void {
    $s = ObservationScene::make();

    markedHost($s, ['tlp' => 'RED', 'pap' => 'AMBER'])->assertCreated();

    $row = DB::table('observations')->first();
    expect($row?->tlp)->toBe('RED')->and($row?->pap)->toBe('AMBER');
});

it('refuses an Analyst or Agent loosening a marking and stores nothing', function (string $as): void {
    $s = ObservationScene::make();

    $errors = Bundles::problems(markedHost($s, ['tlp' => 'GREEN'], $as)->assertUnprocessable());
    markedHost($s, ['pap' => 'CLEAR'], $as)->assertUnprocessable();

    expect($errors)->toContain('record h1')->toContain('only a Lead may loosen')
        ->and(DB::table('observations')->count())->toBe(0);
})->with(['analyst', 'agent']);

it('lets a Lead loosen a marking', function (): void {
    $s = ObservationScene::make();

    markedHost($s, ['tlp' => 'GREEN', 'pap' => 'CLEAR'], 'lead')->assertCreated();

    $row = DB::table('observations')->first();
    expect($row?->tlp)->toBe('GREEN')->and($row?->pap)->toBe('CLEAR');
});

it('measures looseness against the Incident default, not AMBER', function (): void {
    $s = ObservationScene::make();
    $s->lead->patch('/api/incidents/INC-0001', ['default_tlp' => 'RED', 'version' => 1])->assertOk();

    markedHost($s, ['tlp' => 'AMBER'])->assertUnprocessable();
    markedHost($s, ['tlp' => 'RED'])->assertCreated();
});

it('keeps the markings of a record that already exists', function (): void {
    $s = ObservationScene::make();
    markedHost($s, ['tlp' => 'RED'])->assertCreated();

    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('x', 'fs-01', ['tlp' => 'AMBER+STRICT'])], 'other'), JSON_THROW_ON_ERROR))
        ->assertCreated()->assertJsonPath('batch.matched', 1);

    expect(DB::table('observations')->first()?->tlp)->toBe('RED');
});

it('reads older bundle versions but refuses markings in them', function (): void {
    $s = ObservationScene::make();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')], version: '1.3'))->assertCreated()->assertJsonPath('batch.bundle_version', '1.3');
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h2', 'fs-02', ['tlp' => 'RED'])], version: '1.3'))->assertUnprocessable();
});
