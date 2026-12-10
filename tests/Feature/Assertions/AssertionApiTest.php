<?php

declare(strict_types=1);

use App\Assertions\Assertion;
use App\Assertions\AssertionSchemas;
use App\Assertions\AssertionType;
use App\Assertions\MitreTechniques;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;

it('proposes a typed Assertion with support, entities, interval and techniques, and shows it', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $web = Asserted::host($investigator);
    $db = Asserted::host($investigator);
    $observation = Asserted::observation($incident, $investigator);

    $created = $api->post(Asserted::path($incident), [
        'type' => 'lateral_movement',
        'statement' => 'Evidence suggests lateral movement between the two servers.',
        'details' => ['protocol' => 'ssh', 'account' => 'deploy'],
        'subject' => ['kind' => 'entity', 'id' => $web->reference],
        'object' => ['id' => $db->reference],
        'occurred' => ['earliest' => '2026-10-14T03:14:00Z', 'latest' => '2026-10-14T03:17:00Z'],
        'mitre_techniques' => ['t1021.004'],
        'links' => [Asserted::supports($observation)],
        'assessment' => ['confidence' => 'medium', 'rationale' => 'Correlated authentication records.', 'method' => 'model'],
        'reason' => 'First look',
    ])->assertCreated();

    expect($created->json('reference'))->toStartWith('AST-')
        ->and($created->json('hypothesis'))->toBeFalse()
        ->and($created->json('is_current'))->toBeTrue()
        ->and($created->json('revision.number'))->toBe(1)
        ->and($created->json('revision.type'))->toBe('lateral_movement')
        ->and($created->json('revision.type_schema_version'))->toBe(1)
        ->and($created->json('revision.details.protocol'))->toBe('ssh')
        ->and($created->json('revision.subject.reference'))->toBe($web->reference)
        ->and($created->json('revision.object.name'))->toBe(strtoupper((string) $db->current?->typed()->name))
        ->and($created->json('revision.occurred.earliest'))->toBe('2026-10-14T03:14:00+00:00')
        ->and($created->json('revision.mitre_techniques.0'))->toBe(['id' => 'T1021.004', 'name' => 'SSH'])
        ->and($created->json('revision.links.0.kind'))->toBe('observation')
        ->and($created->json('revision.links.0.target_reference'))->toBe($observation->reference)
        ->and($created->json('revision.links.0.summary'))->toBe('Authentication')
        ->and($created->json('revision.reason'))->toBe('First look')
        ->and($created->json('assessment.confidence'))->toBe('medium')
        ->and($created->json('assessment.assessed_by'))->toBe($investigator->username)
        ->and($created->json('proposed_by'))->toBe($investigator->username);

    $shown = $api->get(Asserted::path($incident, '/'.Json::string($created, 'reference')))->assertOk();
    expect($shown->json())->toEqual($created->json());
    expect(Json::rows($api->get(Asserted::path($incident))->assertOk(), 'data'))->toHaveCount(1);
});

it('labels an unsupported claim a Hypothesis and lets it be assessed only as unknown', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);

    $hypothesis = $api->post(Asserted::path($incident), Asserted::body($host, ['assessment' => ['confidence' => 'unknown', 'rationale' => 'Nothing yet.', 'method' => 'analyst']]))->assertCreated();
    expect($hypothesis->json('hypothesis'))->toBeTrue()->and($hypothesis->json('assessment.confidence'))->toBe('unknown');

    $refused = $api->post(Asserted::path($incident), Asserted::body($host, ['assessment' => ['confidence' => 'high', 'rationale' => 'Sure.', 'method' => 'analyst']]))->assertUnprocessable();
    expect($refused->json('code'))->toBe('assertion.unsupported')->and($refused->json('errors'))->toHaveKey('/assessment/confidence');
    expect(Assertion::query()->count())->toBe(1);
});

it('checks details against the JSON Schema of the type and names each problem by pointer', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);

    $bad = $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'exfiltration', 'details' => ['bytes' => -5, 'channel' => 'dns', 'colour' => 'red']]))->assertUnprocessable();
    expect($bad->json('errors'))->toHaveKey('/details/bytes')->and($bad->json('errors'))->toHaveKey('/details');

    $other = $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'other', 'details' => ['note' => 'x']]))->assertUnprocessable();
    expect($other->json('errors'))->toHaveKey('/details/label');
    $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'other', 'details' => ['label' => 'Insider', 'note' => 'free key']]))->assertCreated();
    $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'exfiltration', 'details' => ['bytes' => 10, 'channel' => 'dns']]))->assertCreated();
    $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'exfiltration']))->assertCreated();
});

it('refuses an unknown type, unknown fields and a bad statement', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);

    $bad = $api->post(Asserted::path($incident), ['type' => 'mind_reading', 'statement' => ' ', 'colour' => 'red'])->assertUnprocessable();
    expect($bad->json('errors'))->toHaveKeys(['/type', '/statement', '/colour']);
    $api->post(Asserted::path($incident), Asserted::body($host, ['statement' => str_repeat('x', 2001)]))->assertUnprocessable()->assertJsonPath('errors./statement.0', 'Must be a non-empty string of at most 2000 characters.');
    $api->postRaw(Asserted::path($incident), '{broken')->assertUnprocessable();
});

it('holds each type to its subject and object slots', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $other = Asserted::host($investigator);

    $noObject = $api->post(Asserted::path($incident), Asserted::body($host, ['type' => 'lateral_movement']))->assertUnprocessable();
    expect($noObject->json('errors'))->toHaveKey('/object');
    $noSubject = $api->post(Asserted::path($incident), ['type' => 'execution', 'statement' => 'Ran.'])->assertUnprocessable();
    expect($noSubject->json('errors'))->toHaveKey('/subject');
    $extra = $api->post(Asserted::path($incident), Asserted::body($host, ['object' => ['id' => $other->reference]]))->assertUnprocessable();
    expect($extra->json('errors'))->toHaveKey('/object');
    $missing = $api->post(Asserted::path($incident), Asserted::body($host, ['subject' => ['id' => 'ENT-99999']]))->assertUnprocessable();
    expect($missing->json('errors./subject/id.0'))->toBe('No such Entity.');
});

it('validates technique ids against the vendored ATT&CK list', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);

    $bad = $api->post(Asserted::path($incident), Asserted::body($host, ['mitre_techniques' => ['T1021', 'T9999', 'nonsense']]))->assertUnprocessable();
    expect($bad->json('errors'))->toHaveKeys(['/mitre_techniques/1', '/mitre_techniques/2'])->and($bad->json('errors'))->not->toHaveKey('/mitre_techniques/0');

    $ok = $api->post(Asserted::path($incident), Asserted::body($host, ['mitre_techniques' => ['T1021', 'T1021', 'T1059.001']]))->assertCreated();
    expect(array_column(Json::rows($ok, 'revision.mitre_techniques'), 'id'))->toBe(['T1021', 'T1059.001']);
    expect(MitreTechniques::exists('T1021.001'))->toBeTrue()->and(MitreTechniques::exists('T0001'))->toBeFalse();
});

it('keeps an unknown occurrence time unknown and refuses a reversed interval', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);

    $unknown = $api->post(Asserted::path($incident), Asserted::body($host))->assertCreated();
    expect($unknown->json('revision.occurred'))->toBe(['earliest' => null, 'latest' => null]);
    $half = $api->post(Asserted::path($incident), Asserted::body($host, ['occurred' => ['earliest' => '2026-10-14T03:14:00Z']]))->assertCreated();
    expect($half->json('revision.occurred.latest'))->toBeNull();
    $api->post(Asserted::path($incident), Asserted::body($host, ['occurred' => ['earliest' => '2026-10-15T00:00:00Z', 'latest' => '2026-10-14T00:00:00Z']]))->assertUnprocessable()->assertJsonPath('errors./occurred.0', 'earliest must not be after latest.');
    $api->post(Asserted::path($incident), Asserted::body($host, ['occurred' => ['earliest' => 'last Tuesday']]))->assertUnprocessable();
});

it('links only to Observations of the same Incident and refuses duplicates', function (): void {
    $incident = Incidents::create();
    $elsewhere = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    Incidents::grant($investigator, $elsewhere, Role::Investigator);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $mine = Asserted::observation($incident, $investigator);
    $theirs = Asserted::observation($elsewhere, $investigator, 'root');

    $bad = $api->post(Asserted::path($incident), Asserted::body($host, ['links' => [Asserted::supports($theirs), Asserted::supports($mine), Asserted::supports($mine, 'contradicts'), ['relation' => 'supports', 'observation' => 'OBS-99999']]]))->assertUnprocessable();
    expect($bad->json('errors'))->toHaveKeys(['/links/0/observation', '/links/2', '/links/3/observation'])->and($bad->json('errors'))->not->toHaveKey('/links/1');
    $api->post(Asserted::path($incident), Asserted::body($host, ['links' => [['relation' => 'maybe', 'observation' => $mine->reference]]]))->assertUnprocessable();
    $api->post(Asserted::path($incident), Asserted::body($host, ['links' => [['relation' => 'supports']]]))->assertUnprocessable();
});

it('reads an Assertion only within its own Incident', function (): void {
    $incident = Incidents::create();
    $elsewhere = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    Incidents::grant($investigator, $elsewhere, Role::Investigator);
    $api = Api::as($investigator);
    $created = $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator)))->assertCreated();

    $api->get(Asserted::path($elsewhere, '/'.Json::string($created, 'reference')))->assertNotFound();
    expect(Json::rows($api->get(Asserted::path($elsewhere)), 'data'))->toBe([]);
});

it('lets a Read-only stakeholder read Assertions but withholds the Observations they may not read', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $reader = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    $observation = Asserted::observation($incident, $investigator);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [Asserted::supports($observation)]]))->assertCreated();

    $shown = $reader->get(Asserted::path($incident, '/'.Json::string($created, 'reference')))->assertOk();
    expect($shown->json('revision.links.0.target_reference'))->toBe($observation->reference)
        ->and($shown->json('revision.links.0.content_withheld'))->toBeTrue()
        ->and($shown->json('revision.links.0.summary'))->toBeNull();
    $reader->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator)))->assertForbidden();
    $reader->get(Asserted::path($incident, '/'.Json::string($created, 'reference').'/revisions'))->assertOk();
});

it('answers 403 before 422 on every gated route', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator)))->assertCreated();
    $reference = Json::string($created, 'reference');
    $reader = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    $outsider = Api::as(Incidents::holding(Role::Investigator, Incidents::create()));

    foreach ([['patch', ''], ['post', '/withdraw'], ['post', '/assessments']] as [$verb, $suffix]) {
        $reader->{$verb}(Asserted::path($incident, "/{$reference}{$suffix}"), [])->assertForbidden();
        $outsider->{$verb}(Asserted::path($incident, "/{$reference}{$suffix}"), [])->assertForbidden();
        Api::as($investigator)->{$verb}(Asserted::path($incident, "/{$reference}{$suffix}"), [])->assertUnprocessable();
    }
    $outsider->get(Asserted::path($incident))->assertForbidden();
});

it('needs an open Run from an Agent and records it on the Revision', function (): void {
    $incident = Incidents::create();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $host = Asserted::host(Incidents::holding(Role::Investigator, $incident));

    Agents::api($agent)->idempotent('k1')->post(Asserted::path($incident), Asserted::body($host))->assertStatus(422)->assertJsonPath('code', 'run.required');

    $run = Agents::openRun($agent);
    $created = Agents::api($agent)->inRun($run->id)->idempotent('k2')->post(Asserted::path($incident), Asserted::body($host))->assertCreated();
    expect($created->json('revision.agent_run_id'))->toBe($run->id)->and($created->json('proposed_by'))->toBe($agent->username);
});

it('audits the proposal and each Assessment through the audit trail', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $observation = Asserted::observation($incident, $investigator);
    $created = Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), [
        'links' => [Asserted::supports($observation)],
        'assessment' => ['confidence' => 'low', 'rationale' => 'Weak.', 'method' => 'analyst'],
    ]))->assertCreated();

    $assertionAudit = DB::table('audit_log')->where('entity_type', 'assertions')->where('entity_id', $created->json('id'));
    expect($assertionAudit->count())->toBe(1)
        ->and($assertionAudit->first()?->action)->toBe('created')
        ->and($assertionAudit->first()?->author_id)->toBe($investigator->id);
    expect(DB::table('audit_log')->where('entity_type', 'assessments')->where('entity_id', $created->json('assessment.id'))->count())->toBe(1);
});

it('keeps a closed list of types, each with a versioned schema', function (): void {
    $schemas = app(AssertionSchemas::class);

    foreach (AssertionType::cases() as $type) {
        expect($schemas->versions($type))->not->toBe([], $type->value)
            ->and($schemas->validate($type, $schemas->latest($type), (object) ['label' => 'x']))->toBeArray();
    }
    expect($schemas->validate(AssertionType::Execution, 99, null))->toHaveKey('');
});

it('refuses to change or remove links and Assessments', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $observation = Asserted::observation($incident, $investigator);
    Api::as($investigator)->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), [
        'links' => [Asserted::supports($observation)],
        'assessment' => ['confidence' => 'low', 'rationale' => 'Weak.', 'method' => 'analyst'],
    ]))->assertCreated();

    foreach (['update assertion_links set relation = \'contradicts\'', 'delete from assertion_links', 'truncate assertion_links', 'update assessments set rationale = \'x\'', 'delete from assessments', 'truncate assessments'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::unprepared($sql)))->toThrow(QueryException::class, 'append-only');
    }
});

it('is part of the Incident\'s audit export: the Assertion, each of its Revisions and its Assessments', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $observation = Asserted::observation($incident, $investigator);
    $created = $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [Asserted::supports($observation)]]))->assertCreated();
    $api->patch(Asserted::path($incident, '/'.Json::string($created, 'reference')), ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Reworded', 'subject' => ['id' => $created->json('revision.subject.reference')]])->assertOk();
    $api->post(Asserted::path($incident, '/'.Json::string($created, 'reference').'/assessments'), ['based_on' => DB::table('assertions')->value('current_revision_id'), 'confidence' => 'unknown', 'rationale' => 'x', 'method' => 'analyst'])->assertCreated();

    $rows = Json::rows(Api::as(Principal::factory()->admin()->create())->get("/api/v1/incidents/{$incident->reference}/audit-export")->assertOk(), 'data');

    $byType = static fn (string $type): array => array_values(array_filter($rows, static fn (array $row): bool => $row['entity_type'] === $type));
    expect(array_column($byType('assertions'), 'action'))->toBe(['created', 'updated'])
        ->and($byType('assessments'))->toHaveCount(1);
});

it('refuses a link to a retracted Observation', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $observation = Asserted::observation($incident, $investigator);
    $api->post("/api/v1/incidents/{$incident->reference}/observations/{$observation->reference}/retraction", ['reason' => 'Timezone misread'])->assertSuccessful();

    $refused = $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [Asserted::supports($observation)]]))->assertUnprocessable();
    expect($refused->json('errors./links/0/observation.0'))->toContain('retracted');
});

it('says what beneath an Assertion was retracted or skew corrected, by following links and storing nothing', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $observation = Asserted::observation($incident, $investigator);
    $base = $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [Asserted::supports($observation)]]))->assertCreated();
    $derived = $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [['relation' => 'supports', 'assertion' => Json::string($base, 'reference'), 'revision' => 1]]]))->assertCreated();
    expect($base->json('support_changes'))->toBe([]);

    $api->post("/api/v1/incidents/{$incident->reference}/observations/{$observation->reference}/retraction", ['reason' => 'Timezone misread'])->assertSuccessful();

    $direct = $api->get(Asserted::path($incident, '/'.Json::string($base, 'reference')))->assertOk();
    $through = $api->get(Asserted::path($incident, '/'.Json::string($derived, 'reference')))->assertOk();
    expect($direct->json('support_changes.0'))->toMatchArray(['kind' => 'retraction', 'reference' => $observation->reference, 'via' => null, 'detail' => 'Timezone misread'])
        ->and($through->json('support_changes.0.via'))->toBe($base->json('reference'));
});
