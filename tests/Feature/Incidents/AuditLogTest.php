<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Records\AuditEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;

/** @return array{lead: Api} */
function auditScene(): array
{
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    Principal::factory()->create(['username' => 'ann']);
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();
    $lead->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'Finance breach'])->assertOk();

    return ['lead' => $lead];
}

/**
 * @param  list<array<string, mixed>>  $entries
 * @return list<int>
 */
function sequencesOf(array $entries): array
{
    $sequences = [];
    foreach ($entries as $entry) {
        assert(is_int($entry['sequence']));
        $sequences[] = $entry['sequence'];
    }

    return $sequences;
}

it('records Author, time, before and after for every change, newest first with a rising sequence', function (): void {
    ['lead' => $lead] = auditScene();
    $entries = Api::rows($lead->get('/api/incidents/INC-0001/audit')->assertOk());

    expect($entries)->toHaveCount(3)
        ->and(sequencesOf($entries))->toBe(range(sequencesOf($entries)[0], sequencesOf($entries)[0] - 2))
        ->and($entries[0])->toMatchArray(['author' => 'lead', 'entity_type' => 'incidents', 'action' => 'updated'])
        ->and($entries[0]['before'])->toMatchArray(['title' => 'Finance intrusion', 'version' => 1])
        ->and($entries[0]['after'])->toMatchArray(['title' => 'Finance breach', 'version' => 2])
        ->and($entries[0]['occurred_at'])->not->toBeEmpty()
        ->and($entries[1])->toMatchArray(['entity_type' => 'incident_members', 'action' => 'created', 'before' => null])
        ->and($entries[2])->toMatchArray(['entity_type' => 'incidents', 'action' => 'created', 'before' => null]);
});

it('records a tombstone as a delete', function (): void {
    ['lead' => $lead] = auditScene();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'viewer']);
    $lead->delete('/api/incidents/INC-0001/members/ann?version=1')->assertNoContent();

    $latest = Api::rows($lead->get('/api/incidents/INC-0001/audit?limit=1'))[0];
    expect($latest['action'])->toBe('deleted')
        ->and($latest['before'])->toMatchArray(['deleted_at' => null])
        ->and($latest['after'])->not->toMatchArray(['deleted_at' => null]);
});

it('rejects changes to the audit log in PostgreSQL itself', function (string $sql): void {
    auditScene();
    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'audit_log is append-only');
})->with([
    'update' => "update audit_log set action = 'x'",
    'delete' => 'delete from audit_log',
    'truncate' => 'truncate audit_log',
]);

it('numbers entries from one monotonic sequence across Incidents', function (): void {
    ['lead' => $lead] = auditScene();
    $lead->post('/api/incidents', ['title' => 'Second'])->assertCreated();

    $sequences = [];
    foreach (AuditEntry::query()->orderBy('sequence')->get() as $entry) {
        $sequences[] = $entry->sequence;
    }

    expect($sequences)->toHaveCount(5)->and($sequences)->toBe(range($sequences[0], $sequences[0] + 4));
});
