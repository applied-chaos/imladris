<?php

declare(strict_types=1);

use App\Agents\AgentRun;
use App\Agents\RunClosure;
use App\Evidence\EvidenceAccessEntry;
use App\Incidents\IncidentOwnership;
use App\Incidents\Role;
use App\Models\Principal;
use App\Support\Scalar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;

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
    $holders = DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('column_name', 'incident_id')->pluck('table_name')
        ->map(static fn (mixed $name): string => Scalar::string($name))->all();

    $registered = array_map(static fn ($owned): string => $owned->table, IncidentOwnership::audited());

    expect(array_diff($holders, $registered))->toBe([]);
});

it('includes sub-incidents at any depth by default, each row naming its Incident, and only the one with descendants=false', function (): void {
    $admin = Principal::factory()->admin()->create();
    $top = Incidents::create('Top', author: $admin);
    $child = Incidents::create('Child', $top, $admin);
    $grandchild = Incidents::create('Grandchild', $child, $admin);
    $unrelated = Incidents::create('Unrelated', author: $admin);
    Incidents::grant(Principal::factory()->create(), $grandchild, Role::Investigator, $admin);

    $allResponse = Api::as($admin)->get(exportUri($top->reference))->assertOk();
    $oneResponse = Api::as($admin)->get(exportUri($top->reference).'?descendants=false')->assertOk();
    $all = Json::rows($allResponse, 'data');

    expect(array_unique(Json::column($allResponse, 'incident_reference', 'data')))->toEqualCanonicalizing([$top->reference, $child->reference, $grandchild->reference])
        ->and(array_column($all, 'entity_id'))->not->toContain($unrelated->id)
        ->and(array_unique(Json::column($oneResponse, 'incident_reference', 'data')))->toBe([$top->reference]);
    $grantRow = array_values(array_filter($all, static fn (array $row): bool => $row['entity_type'] === 'role_grants'));
    expect($grantRow)->toHaveCount(1)->and($grantRow[0]['incident_reference'])->toBe($grandchild->reference);
});

it('rejects a descendants value that is not a boolean', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create(author: $admin);

    Api::as($admin)->get(exportUri($incident->reference).'?descendants=maybe')->assertUnprocessable();
});

it('includes the Agent Runs opened in the Incident and its sub-incidents, as the Agent', function (): void {
    $admin = Principal::factory()->admin()->create();
    $top = Incidents::create('Top', author: $admin);
    $child = Incidents::create('Child', $top, $admin);
    $other = Incidents::create('Other', author: $admin);
    $agent = Agents::create();
    $mine = AgentRun::query()->create(['agent_id' => $agent->id, 'incident_id' => $child->id, 'model' => 'claude-x', 'tools' => [], 'purpose' => 'Triage', 'opened_at' => now(), 'last_activity_at' => now()]);
    $elsewhere = AgentRun::query()->create(['agent_id' => $agent->id, 'incident_id' => $other->id, 'model' => 'claude-x', 'tools' => [], 'purpose' => 'Elsewhere', 'opened_at' => now(), 'last_activity_at' => now()]);
    AgentRun::query()->create(['agent_id' => $agent->id, 'incident_id' => null, 'model' => 'claude-x', 'tools' => [], 'purpose' => 'Estate-wide', 'opened_at' => now(), 'last_activity_at' => now()]);
    $mine->close(RunClosure::Explicit);
    $mine->close(RunClosure::Idle);
    $elsewhere->close(RunClosure::Idle);

    $rows = Json::rows(Api::as($admin)->get(exportUri($top->reference))->assertOk(), 'data');
    $runRows = array_values(array_filter($rows, static fn (array $row): bool => $row['entity_type'] === 'agent_runs'));

    expect(array_column($runRows, 'action'))->toBe(['created', 'closed'])
        ->and(array_column($runRows, 'entity_id'))->toBe([$mine->id, $mine->id])
        ->and(array_column($runRows, 'author'))->toBe([$agent->username, $agent->username])
        ->and(array_column($runRows, 'incident_reference'))->toBe([$child->reference, $child->reference])
        ->and($runRows[1]['after'])->toMatchArray(['close_reason' => 'explicit']);
});

it('records an idle close of a Run as the system', function (): void {
    $admin = Principal::factory()->admin()->create();
    $incident = Incidents::create(author: $admin);
    $run = AgentRun::query()->create(['agent_id' => Agents::create()->id, 'incident_id' => $incident->id, 'model' => 'm', 'tools' => [], 'purpose' => 'p', 'opened_at' => now(), 'last_activity_at' => now()]);
    $run->close(RunClosure::Idle);

    $closed = DB::table('audit_log')->where('entity_id', $run->id)->where('action', 'closed')->sole();

    expect($closed->author_id)->toBeNull();
});

it('gives an Administrator without evidence.read_restricted references only for an Incident holding Restricted Evidence', function (): void {
    $incident = Incidents::create('Leak');
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $item = Observed::evidence($incident, "secret\n", $investigator, ['sensitivity' => 'restricted']);
    Reviewed::propose($incident, Api::as($investigator), [], ['statement' => 'The payroll file names wombat.']);
    $admin = Principal::factory()->admin()->create();

    $plain = Api::as($admin)->get(exportUri($incident->reference))->assertOk();
    $withheld = array_filter(Json::rows($plain, 'data'), static fn (array $row): bool => $row['content_withheld'] === true);
    expect(json_encode($plain->json('data')))->not->toContain('wombat')
        ->and($withheld)->not->toBeEmpty()
        ->and(array_column(Json::rows($plain, 'data'), 'entity_id'))->toContain($item->id);

    Incidents::grant($admin, $incident, Role::Investigator);
    expect(json_encode(Api::as($admin)->get(exportUri($incident->reference))->assertOk()->json('data')))->toContain('wombat');
});

it('exports content in full for an Incident with no Restricted Evidence', function (): void {
    $incident = Incidents::create('Open');
    $investigator = Incidents::holding(Role::Investigator, $incident);
    Reviewed::propose($incident, Api::as($investigator), [], ['statement' => 'Plain wombat statement.']);

    $rows = Api::as(Principal::factory()->admin()->create())->get(exportUri($incident->reference))->assertOk();
    expect(json_encode($rows->json('data')))->toContain('wombat')->and(array_values(array_unique(array_map(static fn (array $row): bool => $row['content_withheld'] === true, Json::rows($rows, 'data')))))->toBe([false]);
});
