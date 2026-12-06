<?php

declare(strict_types=1);

use App\Tags\Tag;
use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/** @return array<string, mixed> */
function taggedBundle(string $version = '2.1'): array
{
    return Bundles::make([
        Bundles::host('h1', 'fs-01', ['tags' => ['triage', 'key'], 'category' => 'server']),
        Bundles::ip('ip1', '203.0.113.9', ['tags' => ['triage']]),
        ['type' => 'event', 'id' => 'e1', 'title' => 'Logon', 'time' => '2026-12-04T10:00:00Z', 'kind' => 'authentication', 'tags' => ['triage'], 'category' => 'detection'],
        ['type' => 'verdict', 'id' => 'v1', 'observation' => 'ip1', 'verdict' => 'malicious', 'tags' => ['triage'], 'citations' => [['evidence' => 'EV-001']]],
    ], 'tags', $version);
}

/** @return list<string> */
function tagNames(string $code): array
{
    return array_values(array_map(static fn (mixed $n): string => is_string($n) ? $n : '', DB::table('tag_uses')->join('tags', 'tags.id', '=', 'tag_uses.tag_id')->whereNull('tag_uses.deleted_at')
        ->join('observations', 'observations.id', '=', 'tag_uses.taggable_id')->where('observations.code', $code)->orderBy('tags.name')->pluck('tags.name')->all()));
}

it('applies Tags and a Category, making unknown Tags local and keeping the system Tag', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    Bundles::push($s->analyst, taggedBundle())->assertCreated();

    expect(tagNames('HO-001'))->toBe(['key', 'triage'])
        ->and(Tag::query()->where('name', 'triage')->firstOrFail()->incident_id)->not->toBeNull()
        ->and(Tag::query()->where('name', 'key')->count())->toBe(1)
        ->and(DB::table('observations')->where('code', 'HO-001')->whereNotNull('category_id')->exists())->toBeTrue()
        ->and(DB::table('events')->whereNotNull('category_id')->count())->toBe(1)
        ->and(DB::table('tag_uses')->count())->toBe(5);
});

it('refuses a Category off the list, a Verdict name as a Tag and Tags in an older bundle', function (): void {
    $s = ObservationScene::make();
    $bad = Bundles::make([Bundles::host('h1', 'fs-01', ['category' => 'nonsense']), Bundles::ip('ip1', '203.0.113.9', ['tags' => ['malicious']])], 'bad', '2.1');
    $problems = Bundles::problems(Bundles::push($s->analyst, $bad)->assertStatus(422));
    expect($problems)->toContain('record h1: category:')->and($problems)->toContain('record ip1: tags:');

    $old = Bundles::problems(Bundles::push($s->analyst, taggedBundle('2.0'))->assertStatus(422));
    expect($old)->toContain('tags: needs bundle_version 2.1')->and($old)->toContain('category: needs bundle_version 2.1');
});

it('gives a matched record the missing Tags and removes only those on rollback', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    Bundles::push($s->analyst, taggedBundle())->assertCreated();
    $before = DB::table('tag_uses')->whereNull('deleted_at')->count();

    $again = Bundles::make([Bundles::host('h1', 'fs-01', ['tags' => ['triage', 'extra']])], 'second', '2.1');
    Bundles::push($s->analyst, $again)->assertCreated()->assertJsonPath('batch.matched', 1);
    expect(tagNames('HO-001'))->toBe(['extra', 'key', 'triage']);

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-002/rollback', ['confirm' => 'IM-002'])->assertOk();
    expect(tagNames('HO-001'))->toBe(['key', 'triage'])->and(DB::table('tag_uses')->whereNull('deleted_at')->count())->toBe($before);
});

it('takes the Tags of a created record with it on rollback and brings them back on restore', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    Bundles::push($s->analyst, taggedBundle())->assertCreated();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/rollback', ['confirm' => 'IM-001'])->assertOk();
    expect(DB::table('tag_uses')->whereNull('deleted_at')->count())->toBe(0);
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/records/HO-001/restore')->assertOk();
    expect(tagNames('HO-001'))->toBe(['key', 'triage']);
});
