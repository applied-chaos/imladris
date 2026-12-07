<?php

declare(strict_types=1);

use App\Filters\FilterException;
use App\Filters\FilterList;
use App\Models\Principal;
use Tests\Support\ActionScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/** @return array<string, array<string, mixed>> */
function describedFields(ObservationScene $s, string $list): array
{
    $r = $s->get('filters/fields?list='.$list)->assertOk()->assertJsonPath('list', $list);
    $byName = [];
    foreach (Json::rows($r, 'fields') as $field) {
        assert(is_string($field['name']));
        $byName[$field['name']] = $field;
    }

    return $byName;
}

/** @return list<string> */
function overdueCodes(ObservationScene $s, string $filter): array
{
    return Json::column($s->get('actions?filter='.rawurlencode($filter))->assertOk(), 'code', 'items');
}

it('describes each grammar list with exactly the fields its registry knows', function (FilterList $list): void {
    $s = ObservationScene::make();
    $viewer = Principal::query()->where('username', 'viewer')->firstOrFail();
    $names = array_keys(describedFields($s, $list->value));

    expect($names)->not->toBeEmpty();
    foreach ($names as $name) {
        try {
            $list->check("{$name}:\u{1}", $viewer);
        } catch (FilterException $e) {
            expect($e->getMessage())->not->toStartWith('Unknown filter field');
        }
    }
})->with(array_values(array_filter(FilterList::cases(), static fn (FilterList $l): bool => $l->usesGrammar())));

it('gives enum values, comparators and the Incident\'s own Tags, members and Imports', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'app-01']);
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/tags", ['name' => 'c2', 'color' => 'red'])->assertOk();

    $obs = describedFields($s, 'observations');
    expect($obs['kind']['values'])->toContain('host', 'ip_address')
        ->and($obs['state']['values'])->toBe(['proposed', 'accepted', 'rejected'])
        ->and($obs['verdict']['values'])->toContain('malicious', 'none')
        ->and($obs['tlp']['compares'])->toBeTrue()
        ->and($obs['created']['compares'])->toBeTrue()
        ->and($obs['created']['hint'])->not->toBe('')
        ->and($obs['kind']['compares'])->toBeFalse()
        ->and($obs['tag']['values'])->toContain('c2', 'key')
        ->and($obs['author']['values'])->toContain('analyst', 'lead', 'agent')
        ->and($obs['ip']['values'])->toBe([])
        ->and($obs['ip']['hint'])->toBe('192.0.2.0/24');

    $actions = describedFields($s, 'actions');
    expect($actions['owner']['values'])->toContain('analyst', 'none')
        ->and($actions['overdue']['values'])->toBe(['yes', 'no'])
        ->and($actions['status']['values'])->toBe(['planned', 'in_progress', 'done', 'abandoned'])
        ->and(describedFields($s, 'review')['kind']['values'])->toContain('finding', 'observation')
        ->and(describedFields($s, 'findings')['support']['values'])->toBe(['supported', 'unsupported', 'refuted', 'cycle']);
});

it('refuses the Timeline, an unknown list and people outside the Incident', function (): void {
    $s = ObservationScene::make();
    $s->get('filters/fields?list=timeline')->assertUnprocessable()->assertJsonValidationErrors('list');
    $s->get('filters/fields?list=nope')->assertUnprocessable();
    $s->get('filters/fields')->assertUnprocessable();
    $s->get('filters/fields?list=findings', $s->outsider)->assertNotFound();
});

it('filters actions by overdue', function (): void {
    $s = ObservationScene::make();
    $late = ActionScene::action($s, ['name' => 'Late', 'due' => '2020-01-01']);
    $dropped = ActionScene::action($s, ['name' => 'Dropped', 'due' => '2020-01-01', 'status' => 'abandoned']);
    $open = ActionScene::action($s, ['name' => 'No due']);
    $ahead = ActionScene::action($s, ['name' => 'Ahead', 'due' => '2999-01-01']);

    expect(overdueCodes($s, 'overdue:yes'))->toBe([$late])
        ->and(overdueCodes($s, 'overdue:no'))->toBe([$dropped, $open, $ahead])
        ->and(overdueCodes($s, '-overdue:yes'))->toBe([$dropped, $open, $ahead]);
    $s->get('actions?filter=overdue:maybe')->assertUnprocessable();
});
