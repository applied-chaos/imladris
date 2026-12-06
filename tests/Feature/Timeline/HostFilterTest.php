<?php

declare(strict_types=1);

use App\Jobs\GenerateTimelineExport;
use App\Records\ReviewState;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const HOST_TIMELINE = TimelineScene::BASE.'/timeline';

/** @return array{ObservationScene, string, string, string, string} scene, Host A, Host B, IP on A only, IP on both */
function hostFilterScene(): array
{
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'dc-02']);
    $onA = $s->record('ip_address', ['address' => '10.0.0.1']);
    $shared = $s->record('ip_address', ['address' => '10.0.0.2']);
    ObservationScene::relate($onA, $a, 'assigned-to');
    ObservationScene::relate($shared, $a, 'assigned-to');
    ObservationScene::relate($shared, $b, 'assigned-to');
    TimelineScene::event($s, ['description' => 'direct', 'observations' => [$a]]);
    TimelineScene::event($s, ['description' => 'ip only', 'observations' => [$onA]]);
    TimelineScene::event($s, ['description' => 'shared ip', 'observations' => [$shared]]);
    TimelineScene::event($s, ['description' => 'unrelated']);

    return [$s, $a, $b, $onA, $shared];
}

it('matches Events on an IP Address assigned to the Host by default, and only direct links when off', function (): void {
    [$s, $a] = hostFilterScene();

    $codes = static fn (TestResponse $r): array => Json::column($r, 'code', 'events');
    expect($codes($s->viewer->get(HOST_TIMELINE."?host={$a}&columns=event")))->toBe(['EVT-001', 'EVT-002', 'EVT-003'])
        ->and($codes($s->viewer->get(HOST_TIMELINE."?host={$a}&include_host_ips=0&columns=event")))->toBe(['EVT-001']);
});

it('expands an IP assigned to two Hosts for each of them', function (): void {
    [$s, , $b] = hostFilterScene();

    expect(Json::column($s->viewer->get(HOST_TIMELINE."?host={$b}&columns=event")->assertOk(), 'code', 'events'))->toBe(['EVT-003']);
});

it('ignores rejected assignments', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '10.0.0.9']);
    ObservationScene::relate($ip, $a, 'assigned-to', ReviewState::Rejected);
    TimelineScene::event($s, ['observations' => [$ip]]);

    $s->viewer->get(HOST_TIMELINE."?host={$a}&columns=event")->assertJsonPath('matched', 0);
});

it('saves the option in a saved filter and honours it in exports', function (): void {
    Storage::fake();
    Queue::fake();
    [$s, $a] = hostFilterScene();

    $saved = $s->analyst->post(HOST_TIMELINE.'/filters', ['name' => 'Host direct', 'filters' => ['host' => [$a], 'include_host_ips' => false]])->assertCreated();
    expect($saved->json('filters.include_host_ips'))->toBeFalse();
    $default = $s->analyst->post(HOST_TIMELINE.'/filters', ['name' => 'Host all', 'filters' => ['host' => [$a]]])->assertCreated();
    expect($default->json('filters.include_host_ips'))->toBeTrue();

    $id = Json::string($s->viewer->post(HOST_TIMELINE.'/exports', ['format' => 'json', 'filters' => ['host' => [$a], 'include_host_ips' => false]])->assertStatus(202), 'id');
    app()->call([new GenerateTimelineExport($id), 'handle']);
    $doc = $s->viewer->get(HOST_TIMELINE."/exports/{$id}/download")->assertOk();
    expect($doc->json('matched'))->toBe(1)->and($doc->json('filter.include_host_ips'))->toBeFalse();
});
