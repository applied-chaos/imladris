<?php

declare(strict_types=1);

use App\Evidence\EvidenceAccessEntry;
use App\Incidents\IncidentOwnership;
use App\Incidents\Role;
use App\Models\Principal;
use App\Support\Scalar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;
use Tests\Support\Json;

function exportUri(string $reference): string
{
    return "/api/v1/incidents/{$reference}/audit-export";
}

it('exports the audit history of an Incident and what it owns, in order, and nothing of another Incident', function (): void {
    Queue::fake();
    $store = FakeObjectStore::install();
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    $incident = Incidents::create('Phishing', author: $admin);
    $other = Incidents::create('Other', author: $admin);
    $sam = Principal::factory()->create(['username' => 'sam']);
    $grant = Incidents::grant($sam, $incident, Role::Investigator, $admin);
    Incidents::grant($sam, $other, Role::Investigator, $admin);
    $item = Evidence::upload(Api::as($sam), $store, $incident, 'log line');
    EvidenceAccessEntry::query()->create(['evidence_item_id' => $item->id, 'principal_id' => $sam->id, 'requested' => '0-3', 'served' => '0-3', 'bytes_served' => 4, 'occurred_at' => now()]);
    $grant->tombstone(1, $admin);

    $rows = Json::rows(Api::as($admin)->get(exportUri($incident->reference))->assertOk(), 'data');

    $touched = array_values(array_unique(array_map(static fn (array $row): string => Scalar::string($row['entity_type']).':'.Scalar::string($row['entity_id']), $rows)));
    sort($touched);
    $expected = ["incidents:{$incident->id}", "role_grants:{$grant->id}", "evidence_items:{$item->id}", 'evidence_access_log:'.Scalar::string(EvidenceAccessEntry::query()->value('id'))];
    sort($expected);
    $sequences = array_column($rows, 'sequence');
    $sorted = $sequences;
    sort($sorted);

    expect($touched)->toBe($expected)
        ->and($sequences)->toBe($sorted)
        ->and(array_column($rows, 'entity_id'))->not->toContain($other->id)
        ->and($rows[0])->toMatchArray(['entity_type' => 'incidents', 'entity_id' => $incident->id, 'action' => 'created', 'author' => 'root', 'before' => null])
        ->and($rows[0]['after'])->toBeArray()->toHaveKey('title', 'Phishing')
        ->and($rows[0]['occurred_at'])->toBeString();
    $grantActions = array_column(array_filter($rows, static fn (array $row): bool => $row['entity_id'] === $grant->id), 'action');
    expect($grantActions)->toBe(['created', 'deleted']);
});

it('shows system actions with no author', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create(author: $admin);
    DB::table('audit_log')->insert(['occurred_at' => now(), 'author_id' => null, 'entity_type' => 'incidents', 'entity_id' => $incident->id, 'action' => 'updated', 'before' => null, 'after' => null]);

    $rows = Json::rows(Api::as($admin)->get(exportUri($incident->reference))->assertOk(), 'data');

    expect(end($rows))->toMatchArray(['author_id' => null, 'author' => null, 'action' => 'updated']);
});

it('pages with a cursor', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create(author: $admin);
    foreach (range(1, 3) as $i) {
        Incidents::grant(Principal::factory()->create(), $incident, Role::Agent, $admin);
    }

    $first = Api::as($admin)->get(exportUri($incident->reference).'?limit=2')->assertOk();
    $cursor = Json::string($first, 'next_cursor');
    $second = Api::as($admin)->get(exportUri($incident->reference).'?limit=2&cursor='.urlencode($cursor))->assertOk();

    expect(Json::rows($first, 'data'))->toHaveCount(2)
        ->and(Json::rows($second, 'data'))->toHaveCount(2)
        ->and(array_merge(array_column(Json::rows($first, 'data'), 'sequence'), array_column(Json::rows($second, 'data'), 'sequence')))->toHaveCount(4);
});

it('records each export in the audit log', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create(author: $admin);

    Api::as($admin)->get(exportUri($incident->reference))->assertOk();

    $entry = DB::table('audit_log')->where('entity_id', $incident->id)->where('action', 'exported')->sole();
    expect($entry->author_id)->toBe($admin->id)->and($entry->entity_type)->toBe('incidents');
});

it('is for Administrators only, even for an Investigator of that Incident', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);

    Api::as($investigator)->get(exportUri($incident->reference))->assertForbidden();
    Api::as(Principal::factory()->create())->get(exportUri($incident->reference))->assertForbidden();
});

it('answers 404 to an Administrator for an Incident that does not exist', function (): void {
    Api::as(Principal::factory()->admin()->create())->get(exportUri('INC-999'))->assertNotFound();
});

it('knows every table that holds an incident_id, so an owned table is never left out of the export', function (): void {
    $exempt = ['agent_runs'];
    $holders = DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('column_name', 'incident_id')->pluck('table_name')
        ->map(static fn (mixed $name): string => Scalar::string($name))->all();

    $registered = array_map(static fn ($owned): string => $owned->table, IncidentOwnership::tables());

    expect(array_diff($holders, $registered, $exempt))->toBe([]);
});
