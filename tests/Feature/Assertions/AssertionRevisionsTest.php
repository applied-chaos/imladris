<?php

declare(strict_types=1);

use App\Assertions\Assertion;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;

use function Pest\Laravel\travel;

/**
 * An Incident, an Investigator on it and an API client for them.
 *
 * @return array{Incident, Principal, Api}
 */
function investigation(): array
{
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);

    return [$incident, $investigator, Api::as($investigator)];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return TestResponse<Response>
 */
function propose(Api $api, Incident $incident, Principal $by, array $overrides = []): TestResponse
{
    return $api->post(Asserted::path($incident), Asserted::body(Asserted::host($by), $overrides))->assertCreated();
}

it('revises with the whole new content and keeps every earlier Revision', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator, ['statement' => 'First wording']);
    $reference = Json::string($created, 'reference');
    $first = Json::string($created, 'revision.id');

    $revised = $api->patch(Asserted::path($incident, "/{$reference}"), [
        'based_on' => $first,
        'reason' => 'Widened the window',
        'type' => 'execution',
        'statement' => 'Second wording',
        'subject' => ['id' => $created->json('revision.subject.reference')],
        'occurred' => ['earliest' => '2026-10-14T03:00:00Z', 'latest' => '2026-10-14T04:00:00Z'],
    ])->assertOk();

    expect($revised->json('revision.number'))->toBe(2)
        ->and($revised->json('revision.statement'))->toBe('Second wording')
        ->and($revised->json('revision.reason'))->toBe('Widened the window')
        ->and($revised->json('revision.id'))->not->toBe($first);

    $history = $api->get(Asserted::path($incident, "/{$reference}/revisions"))->assertOk();
    expect(Json::rows($history, 'data'))->toHaveCount(2)
        ->and($history->json('data.0.statement'))->toBe('Second wording')
        ->and($history->json('data.1.statement'))->toBe('First wording')
        ->and($history->json('data.1.occurred.earliest'))->toBeNull();
    expect(Assertion::query()->firstOrFail()->occurred_earliest?->toIso8601String())->toBe('2026-10-14T03:00:00+00:00');
});

it('answers 409 with the current Assertion when the change is based on an older Revision', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator);
    $reference = Json::string($created, 'reference');
    $body = ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Changed', 'subject' => ['id' => $created->json('revision.subject.reference')]];
    $api->patch(Asserted::path($incident, "/{$reference}"), $body)->assertOk();

    $stale = $api->patch(Asserted::path($incident, "/{$reference}"), [...$body, 'statement' => 'Lost update'])->assertConflict();
    expect($stale->json('code'))->toBe('version.stale')
        ->and($stale->json('current.revision.statement'))->toBe('Changed')
        ->and($stale->json('current.revision.number'))->toBe(2);
    $api->patch(Asserted::path($incident, "/{$reference}"), [...$body, 'based_on' => 'not-a-uuid'])->assertUnprocessable();
});

it('shows an Assertion as it was recorded at an earlier time', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator, ['statement' => 'First wording', 'assessment' => ['confidence' => 'unknown', 'rationale' => 'Too early.', 'method' => 'analyst']]);
    $reference = Json::string($created, 'reference');
    travel(2)->hours();
    $api = Api::as($investigator);
    $api->patch(Asserted::path($incident, "/{$reference}"), [
        'based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Second wording', 'subject' => ['id' => $created->json('revision.subject.reference')],
        'assessment' => ['confidence' => 'unknown', 'rationale' => 'Still unsure.', 'method' => 'analyst'],
    ])->assertOk();

    $then = $api->get(Asserted::path($incident, "/{$reference}?as_of=2026-12-10T10:00:00Z"))->assertOk();
    expect($then->json('revision.statement'))->toBe('First wording')
        ->and($then->json('is_current'))->toBeFalse()
        ->and($then->json('assessment.rationale'))->toBe('Too early.')
        ->and(Json::rows($then, 'assessments'))->toHaveCount(1);
    $now = $api->get(Asserted::path($incident, "/{$reference}"))->assertOk();
    expect($now->json('revision.statement'))->toBe('Second wording')->and(Json::rows($now, 'assessments'))->toHaveCount(2);

    $api->get(Asserted::path($incident, "/{$reference}?as_of=2026-12-10T08:00:00Z"))->assertNotFound()->assertJsonPath('code', 'assertion.not_yet_recorded');
    $listed = $api->get(Asserted::path($incident, '?as_of=2026-12-10T10:00:00Z'))->assertOk();
    expect($listed->json('data.0.revision.statement'))->toBe('First wording');
    expect(Json::rows($api->get(Asserted::path($incident, '?as_of=2026-12-10T08:00:00Z')), 'data'))->toBe([]);
});

it('links to an exact Revision of another Assertion and shows when that Assertion has moved on', function (): void {
    [$incident, $investigator, $api] = investigation();
    $base = propose($api, $incident, $investigator, ['statement' => 'Base claim']);
    $baseRef = Json::string($base, 'reference');

    $derived = propose($api, $incident, $investigator, ['statement' => 'Depends on base', 'links' => [['relation' => 'supports', 'assertion' => $baseRef, 'revision' => 1]]]);
    expect($derived->json('revision.links.0'))->toMatchArray(['kind' => 'assertion', 'target_reference' => $baseRef, 'revision_number' => 1, 'revision_id' => $base->json('revision.id'), 'target_is_current' => true, 'summary' => 'Base claim'])
        ->and($derived->json('hypothesis'))->toBeFalse();

    $api->patch(Asserted::path($incident, "/{$baseRef}"), ['based_on' => Json::string($base, 'revision.id'), 'type' => 'execution', 'statement' => 'Base claim, reworded', 'subject' => ['id' => $base->json('revision.subject.reference')]])->assertOk();

    $shown = $api->get(Asserted::path($incident, '/'.Json::string($derived, 'reference')))->assertOk();
    expect($shown->json('revision.links.0.target_is_current'))->toBeFalse()
        ->and($shown->json('revision.links.0.revision_number'))->toBe(1)
        ->and($shown->json('revision.links.0.summary'))->toBe('Base claim');

    $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [['relation' => 'supports', 'assertion' => $baseRef, 'revision' => 7]]]))->assertUnprocessable()->assertJsonPath('errors./links/0/revision.0', 'Name the number of an existing Revision of that Assertion.');
    $api->post(Asserted::path($incident), Asserted::body(Asserted::host($investigator), ['links' => [['relation' => 'supports', 'assertion' => $baseRef]]]))->assertUnprocessable();
});

it('keeps the links of earlier Revisions when a later Revision drops them', function (): void {
    [$incident, $investigator, $api] = investigation();
    $observation = Asserted::observation($incident, $investigator);
    $created = propose($api, $incident, $investigator, ['links' => [Asserted::supports($observation)]]);
    $reference = Json::string($created, 'reference');

    $revised = $api->patch(Asserted::path($incident, "/{$reference}"), ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Now unsupported', 'subject' => ['id' => $created->json('revision.subject.reference')]])->assertOk();

    expect($revised->json('hypothesis'))->toBeTrue()->and($revised->json('revision.links'))->toBe([]);
    $history = $api->get(Asserted::path($incident, "/{$reference}/revisions"));
    expect($history->json('data.1.links.0.target_reference'))->toBe($observation->reference);
    expect(DB::table('assertion_links')->count())->toBe(1);
});

it('refuses a link that would make an Assertion depend on itself, directly or through others', function (): void {
    [$incident, $investigator, $api] = investigation();
    $a = propose($api, $incident, $investigator, ['statement' => 'A']);
    $b = propose($api, $incident, $investigator, ['statement' => 'B', 'links' => [['relation' => 'supports', 'assertion' => Json::string($a, 'reference'), 'revision' => 1]]]);
    $c = propose($api, $incident, $investigator, ['statement' => 'C', 'links' => [['relation' => 'contradicts', 'assertion' => Json::string($b, 'reference'), 'revision' => 1]]]);
    $revise = fn (TestResponse $of, array $links) => $api->patch(Asserted::path($incident, '/'.Json::string($of, 'reference')), [
        'based_on' => Json::string($of, 'revision.id'), 'type' => 'execution', 'statement' => 'Revised', 'subject' => ['id' => $of->json('revision.subject.reference')], 'links' => $links,
    ]);

    $self = $revise($a, [['relation' => 'supports', 'assertion' => Json::string($a, 'reference'), 'revision' => 1]])->assertUnprocessable();
    expect($self->json('code'))->toBe('assertion.link_cycle')->and($self->json('errors'))->toHaveKey('/links/0');
    $direct = $revise($a, [['relation' => 'supports', 'assertion' => Json::string($b, 'reference'), 'revision' => 1]])->assertUnprocessable();
    expect($direct->json('code'))->toBe('assertion.link_cycle');
    $transitive = $revise($a, [['relation' => 'supports', 'assertion' => Json::string($c, 'reference'), 'revision' => 1]])->assertUnprocessable();
    expect($transitive->json('code'))->toBe('assertion.link_cycle');
    expect(Assertion::query()->whereKey($a->json('id'))->firstOrFail()->current_revision_id)->toBe($a->json('revision.id'));

    $revise($b, [])->assertOk();
    $revise($a, [['relation' => 'supports', 'assertion' => Json::string($b, 'reference'), 'revision' => 1]])->assertOk();
});

it('lets the proposer withdraw, keeps the Assertion on record and refuses further change', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator);
    $reference = Json::string($created, 'reference');
    $other = Api::as(Incidents::holding(Role::Investigator, $incident));
    $path = Asserted::path($incident, "/{$reference}/withdraw");

    $refused = $other->post($path, ['based_on' => Json::string($created, 'revision.id')])->assertForbidden();
    expect($refused->json('code'))->toBe('assertion.not_proposer');

    $withdrawn = $api->post($path, ['based_on' => Json::string($created, 'revision.id'), 'reason' => 'Mistaken'])->assertOk();
    expect($withdrawn->json('revision.withdrawn'))->toBeTrue()
        ->and($withdrawn->json('revision.number'))->toBe(2)
        ->and($withdrawn->json('revision.reason'))->toBe('Mistaken')
        ->and(Assertion::query()->firstOrFail()->withdrawn)->toBeTrue();
    $again = $api->post($path, ['based_on' => Json::string($created, 'revision.id')])->assertOk();
    expect($again->json('revision.id'))->toBe($withdrawn->json('revision.id'));

    $body = ['based_on' => Json::string($withdrawn, 'revision.id'), 'type' => 'execution', 'statement' => 'Back again', 'subject' => ['id' => $created->json('revision.subject.reference')]];
    $api->patch(Asserted::path($incident, "/{$reference}"), $body)->assertConflict()->assertJsonPath('code', 'assertion.withdrawn');
    $api->post(Asserted::path($incident, "/{$reference}/assessments"), ['based_on' => Json::string($withdrawn, 'revision.id'), 'confidence' => 'unknown', 'rationale' => 'x', 'method' => 'analyst'])->assertConflict();
    expect(Json::rows($api->get(Asserted::path($incident, '?withdrawn=1')), 'data'))->toHaveCount(1)
        ->and(Json::rows($api->get(Asserted::path($incident, '?withdrawn=0')), 'data'))->toBe([]);
    expect(Json::rows($api->get(Asserted::path($incident, "/{$reference}/revisions")), 'data'))->toHaveCount(2);
});

it('records Assessments with author, method and rationale, the latest on a Revision superseding the rest', function (): void {
    [$incident, $investigator, $api] = investigation();
    $observation = Asserted::observation($incident, $investigator);
    $created = propose($api, $incident, $investigator, ['links' => [Asserted::supports($observation)]]);
    $reference = Json::string($created, 'reference');
    $path = Asserted::path($incident, "/{$reference}/assessments");
    $revision = Json::string($created, 'revision.id');

    expect($created->json('assessment'))->toBeNull();
    $low = $api->post($path, ['based_on' => $revision, 'confidence' => 'low', 'rationale' => 'One log line.', 'method' => 'analyst'])->assertCreated();
    expect($low->json('assessment'))->toMatchArray(['confidence' => 'low', 'rationale' => 'One log line.', 'method' => 'analyst', 'assessed_by' => $investigator->username, 'revision_number' => 1]);

    $high = $api->post($path, ['based_on' => $revision, 'confidence' => 'medium', 'rationale' => 'Second source.', 'method' => 'model'])->assertCreated();
    expect($high->json('assertion.assessment.confidence'))->toBe('medium')
        ->and(array_column(Json::rows($high, 'assertion.assessments'), 'confidence'))->toBe(['low', 'medium']);

    $api->post($path, ['based_on' => $revision, 'confidence' => 'certain', 'rationale' => '', 'method' => 'vibes'])->assertUnprocessable()->assertJsonStructure(['errors' => ['/confidence', '/method', '/rationale']]);
});

it('ties an Assessment to the Revision it judged, so a new Revision starts unassessed', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator, ['assessment' => ['confidence' => 'unknown', 'rationale' => 'Early.', 'method' => 'analyst']]);
    $reference = Json::string($created, 'reference');

    $revised = $api->patch(Asserted::path($incident, "/{$reference}"), ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Reworded', 'subject' => ['id' => $created->json('revision.subject.reference')]])->assertOk();
    expect($revised->json('assessment'))->toBeNull()->and(Json::rows($revised, 'assessments'))->toHaveCount(1);

    $stale = $api->post(Asserted::path($incident, "/{$reference}/assessments"), ['based_on' => Json::string($created, 'revision.id'), 'confidence' => 'unknown', 'rationale' => 'Late.', 'method' => 'analyst'])->assertConflict();
    expect($stale->json('code'))->toBe('version.stale')->and($stale->json('current.revision.number'))->toBe(2);
});

it('refuses an Assessment above unknown on a Revision with no supporting link', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator);

    $api->post(Asserted::path($incident, '/'.Json::string($created, 'reference').'/assessments'), ['based_on' => Json::string($created, 'revision.id'), 'confidence' => 'medium', 'rationale' => 'Gut.', 'method' => 'analyst'])
        ->assertUnprocessable()->assertJsonPath('code', 'assertion.unsupported');
});

it('lets only the proposer or a Reviewer add a Revision or an Assessment, and shows the latest Assessment of each author', function (): void {
    [$incident, $investigator, $api] = investigation();
    $observation = Asserted::observation($incident, $investigator);
    $created = propose($api, $incident, $investigator, ['links' => [Asserted::supports($observation)]]);
    $reference = Json::string($created, 'reference');
    $revision = Json::string($created, 'revision.id');
    $assessments = Asserted::path($incident, "/{$reference}/assessments");
    $assess = static fn (string $confidence) => ['based_on' => $revision, 'confidence' => $confidence, 'rationale' => 'Because.', 'method' => 'analyst'];
    $revise = ['based_on' => $revision, 'type' => 'execution', 'statement' => 'Other wording', 'subject' => ['id' => $created->json('revision.subject.reference')]];

    $peer = Api::as(Incidents::holding(Role::Investigator, $incident));
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);
    $asAgent = Agents::api($agent)->inRun($run->id);
    foreach ([$peer, $asAgent] as $other) {
        $other->idempotent('a1')->post($assessments, $assess('low'))->assertForbidden()->assertJsonPath('code', 'assertion.not_author');
        $other->idempotent('r1')->patch(Asserted::path($incident, "/{$reference}"), $revise)->assertForbidden()->assertJsonPath('code', 'assertion.not_author');
    }

    $api->post($assessments, $assess('low'))->assertCreated();
    $reviewer = Api::as(Incidents::holding(Role::Reviewer, $incident));
    $reviewer->post($assessments, $assess('medium'))->assertCreated();
    $latest = $api->post($assessments, $assess('high'))->assertCreated();

    $current = Json::rows($latest, 'assertion.current_assessments');
    expect($current)->toHaveCount(2)
        ->and(array_column($current, 'confidence'))->toEqualCanonicalizing(['high', 'medium'])
        ->and(Json::rows($latest, 'assertion.assessments'))->toHaveCount(3);
    $reviewer->patch(Asserted::path($incident, "/{$reference}"), $revise)->assertOk();
});

it('refuses an Agent withdrawing an Investigator\'s Assertion', function (): void {
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator);
    $reference = Json::string($created, 'reference');
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $asAgent = Agents::api($agent)->inRun(Agents::openRun($agent)->id);

    $asAgent->idempotent('w1')->post(Asserted::path($incident, "/{$reference}/withdraw"), ['based_on' => Json::string($created, 'revision.id')])->assertForbidden()->assertJsonPath('code', 'assertion.not_proposer');
});

it('filters a list as of a time by the type and withdrawn state of the Revision in force then', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    [$incident, $investigator, $api] = investigation();
    $created = propose($api, $incident, $investigator);
    $reference = Json::string($created, 'reference');
    travel(2)->hours();
    $api = Api::as($investigator);
    $revised = $api->patch(Asserted::path($incident, "/{$reference}"), [
        'based_on' => Json::string($created, 'revision.id'), 'type' => 'other', 'statement' => 'Something else', 'subject' => ['id' => $created->json('revision.subject.reference')], 'details' => ['label' => 'Unclear'],
    ])->assertOk();
    $api->post(Asserted::path($incident, "/{$reference}/withdraw"), ['based_on' => Json::string($revised, 'revision.id'), 'reason' => 'Mistaken'])->assertOk();

    $listed = static fn (string $query): array => Json::column($api->get(Asserted::path($incident, "?as_of=2026-12-10T10:00:00Z&{$query}"))->assertOk(), 'reference', 'data');
    expect($listed('type=execution'))->toBe([$reference])
        ->and($listed('type=other'))->toBe([])
        ->and($listed('withdrawn=0'))->toBe([$reference])
        ->and($listed('withdrawn=1'))->toBe([]);
});
