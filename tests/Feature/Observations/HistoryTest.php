<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/**
 * @param  TestResponse<Response>  $history
 * @return list<string>
 */
function historyActions(TestResponse $history): array
{
    return array_map(static function (array $e): string {
        $action = is_string($e['action'] ?? null) ? $e['action'] : '';
        $subject = is_string($e['subject'] ?? null) ? $e['subject'] : '';

        return "{$action} {$subject}";
    }, Json::rows($history, 'entries'));
}

/**
 * @param  list<array<string, mixed>>  $entries
 * @return array{changes: list<array<string, string>>}
 */
function historyEntry(array $entries, string $subject): array
{
    foreach ($entries as $entry) {
        if ($entry['subject'] === $subject) {
            /** @var array{changes: list<array<string, string>>} $entry */
            return $entry;
        }
    }
    throw new RuntimeException("No history entry for {$subject}");
}

it('shows every change to an Observation, newest first, with before and after values', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01', 'os' => 'Windows']);
    $s->lead->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => 1, 'os' => 'Windows 2022', 'host_type' => 'virtual'])->assertOk();

    $history = $s->get("observations/{$host}/history")->assertOk()->assertJsonPath('total', 2)->assertJsonPath('next_cursor', null);
    $entries = Json::rows($history, 'entries');
    expect($entries[0]['action'])->toBe('edited')->and($entries[0]['author'])->toBe('lead')->and($entries[0]['subject'])->toBe("Observation {$host}")
        ->and($entries[0]['changes'])->toContain(['field' => 'os', 'before' => 'Windows', 'after' => 'Windows 2022'], ['field' => 'host_type', 'before' => '', 'after' => 'virtual'])
        ->and($entries[1]['action'])->toBe('created')->and($entries[1]['author'])->toBe('analyst');
});

it('includes Citations, Relationships and Merges that touch the Observation', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    $s->analyst->post("/api/incidents/INC-0001/observations/{$a}/citations", ['evidence' => 'EV-001', 'stance' => 'refutes'])->assertCreated();
    ObservationScene::relate($ip, $a, 'assigned-to');
    $merge = Json::string($s->analyst->post("/api/incidents/INC-0001/observations/{$b}/merge", [
        ...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']],
    ])->assertCreated(), 'id');

    $subjects = historyActions($s->get("observations/{$a}/history"));
    expect($subjects)->toContain("created Observation {$a}", 'created Citation EV-001', 'created Relationship RL-001', 'created Relationship RL-002', 'created Merge');

    $absorbed = historyActions($s->get("observations/{$b}/history"));
    expect($absorbed)->toContain("merged Observation {$b}");

    $s->analyst->post("/api/incidents/INC-0001/merges/{$merge}/reverse")->assertOk();
    $after = historyActions($s->get("observations/{$b}/history"));
    expect($after)->toContain("unmerged Observation {$b}", 'reversed Merge', 'deleted Relationship RL-002');
});

it('shows a Citation\'s Evidence and stance, and where a Service lives, in words', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    $service = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $host]);
    $s->analyst->post("/api/incidents/INC-0001/observations/{$service}/citations", ['evidence' => 'EV-001'])->assertCreated();

    $entries = Json::rows($s->get("observations/{$service}/history"), 'entries');
    $created = historyEntry($entries, "Observation {$service}");
    $citation = historyEntry($entries, 'Citation EV-001');
    expect($created['changes'])->toContain(['field' => 'host', 'before' => '', 'after' => $host])
        ->and($citation['changes'])->toContain(['field' => 'stance', 'before' => '', 'after' => 'supports'], ['field' => 'evidence', 'before' => '', 'after' => 'EV-001']);
});

it('pages with a cursor and is closed to outsiders', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    foreach ([1, 2, 3] as $version) {
        $s->analyst->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => $version, 'os' => "v{$version}"])->assertOk();
    }

    $first = $s->get("observations/{$host}/history?limit=3")->assertOk()->assertJsonPath('total', 4)->assertJsonCount(3, 'entries');
    $cursor = $first->json('next_cursor');
    assert(is_int($cursor));
    $second = $s->get("observations/{$host}/history?limit=3&cursor={$cursor}")->assertJsonCount(1, 'entries')->assertJsonPath('next_cursor', null);
    expect(Json::string($second, 'entries.0.action'))->toBe('created');
    $s->get("observations/{$host}/history?limit=0")->assertUnprocessable();
    $s->outsider->get("/api/incidents/INC-0001/observations/{$host}/history")->assertNotFound();
});
