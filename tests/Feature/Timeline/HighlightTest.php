<?php

declare(strict_types=1);

use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const HL_TIMELINE = TimelineScene::BASE.'/timeline';

/** @return list<string> */
function highlightCodes(ObservationScene $s, string $query): array
{
    $codes = $s->viewer->get(HL_TIMELINE.$query)->assertOk()->json('events.*.code');
    assert(is_array($codes));

    return array_values(array_filter($codes, is_string(...)));
}

it('stripes an Event with the colour of its first coloured Tag in Tag order and filters on Tags, Category and Highlights', function (): void {
    $s = ObservationScene::make();
    $a = TimelineScene::event($s, ['description' => 'A', 'time' => '2026-11-28T01:00:00Z', 'category' => 'detection']);
    $b = TimelineScene::event($s, ['description' => 'B', 'time' => '2026-11-28T02:00:00Z']);
    $c = TimelineScene::event($s, ['description' => 'C', 'time' => '2026-11-28T03:00:00Z']);
    $tags = fn (string $code): string => TimelineScene::BASE."/events/{$code}/tags";

    $s->analyst->post($tags($a), ['name' => 'zeta', 'color' => 'blue'])->assertOk();
    $s->analyst->post($tags($a), ['name' => 'alpha', 'color' => 'red'])->assertOk();
    $s->analyst->post($tags($b), ['name' => 'plain'])->assertOk();

    $response = $s->viewer->get(HL_TIMELINE)->assertOk();
    expect($response->json('events.0.highlight'))->toBe('red')->and($response->json('events.1.highlight'))->toBeNull()->and($response->json('events.2.highlight'))->toBeNull();

    expect(highlightCodes($s, '?tag[]=plain'))->toBe([$b])
        ->and(highlightCodes($s, '?tag[]=plain&tag[]=zeta'))->toBe([$a, $b])
        ->and(highlightCodes($s, '?highlighted=1'))->toBe([$a])
        ->and(highlightCodes($s, '?category=detection'))->toBe([$a])
        ->and(highlightCodes($s, '?category=recovery'))->toBe([])
        ->and(highlightCodes($s, ''))->toBe([$a, $b, $c]);
});

it('exports Tags and Category as columns', function (): void {
    $s = ObservationScene::make();
    $a = TimelineScene::event($s, ['category' => 'detection']);
    $s->analyst->post(TimelineScene::BASE."/events/{$a}/tags", ['name' => 'key'])->assertOk();

    $timeline = $s->viewer->get(HL_TIMELINE.'?columns[]=tags&columns[]=category')->assertOk();
    expect($timeline->json('columns.*.key'))->toBe(['time', 'tags', 'category'])
        ->and($timeline->json('events.0.category'))->toBe('detection');
});

it('loads a saved filter stored before Tags existed', function (): void {
    $s = ObservationScene::make();
    $id = $s->analyst->post(TimelineScene::BASE.'/timeline/filters', ['name' => 'old', 'filters' => ['kind' => 'network']])->assertCreated()->json('id');
    $list = $s->viewer->get(TimelineScene::BASE.'/timeline/filters')->assertOk();
    expect($list->json('0.filters.tag'))->toBe([])->and($list->json('0.filters.highlighted'))->toBeFalse()->and($id)->not->toBeNull();
});

it('takes the shared filter grammar on the Timeline, with negation, and refuses a bad term', function (): void {
    $s = ObservationScene::make();
    $a = TimelineScene::event($s, ['description' => 'Beacon', 'time' => '2026-11-27T01:00:00Z', 'category' => 'detection']);
    $b = TimelineScene::event($s, ['description' => 'Logon', 'time' => '2026-11-28T02:00:00Z']);
    $s->analyst->post(TimelineScene::BASE."/events/{$a}/tags", ['name' => 'key'])->assertOk();

    expect(highlightCodes($s, '?filter='.urlencode('highlighted:yes')))->toBe([$a])
        ->and(highlightCodes($s, '?filter='.urlencode('-highlighted:yes')))->toBe([$b])
        ->and(highlightCodes($s, '?filter='.urlencode('time:>=2026-11-28')))->toBe([$b])
        ->and(highlightCodes($s, '?filter='.urlencode('beacon cited:no')))->toBe([$a])
        ->and(highlightCodes($s, '?filter='.urlencode('state:accepted').'&tag[]=key'))->toBe([$a]);

    $s->viewer->get(HL_TIMELINE.'?filter='.urlencode('colour:red'))->assertUnprocessable()->assertJsonValidationErrors('filter');
    $s->viewer->get(HL_TIMELINE.'?filter='.urlencode('time:soon'))->assertUnprocessable();
});
