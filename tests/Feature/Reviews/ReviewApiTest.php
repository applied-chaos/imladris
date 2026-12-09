<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Reviews\Review;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Reviewed;

it('lets a Reviewer accept, shows the derived Disposition and status, and keeps the Review in the audit log', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer, $person] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [Asserted::supports(Asserted::observation($incident, $investigator))]);

    $before = $api->get(Asserted::path($incident, "/{$reference}"))->assertOk();
    expect($before->json('disposition'))->toBe('proposed')->and($before->json('review_status'))->toBe('unreviewed')->and($before->json('review'))->toBeNull();

    $made = Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    expect($made->json('review.decision'))->toBe('accept')
        ->and($made->json('review.reviewed_by'))->toBe($person->username)
        ->and($made->json('review.revision_number'))->toBe(1)
        ->and($made->json('assertion.disposition'))->toBe('accepted')
        ->and($made->json('assertion.review_status'))->toBe('reviewed')
        ->and($api->get(Asserted::path($incident, "/{$reference}"))->json('disposition'))->toBe('accepted')
        ->and(DB::table('audit_log')->where('entity_type', 'reviews')->where('action', 'created')->count())->toBe(1);
});

it('records each decision as its Disposition and ties a supersede to the Assertion that replaces it', function (string $decision, string $disposition): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);
    [$replacement] = Reviewed::propose($incident, $api, []);
    $body = ['based_on' => $revision, 'decision' => $decision, 'rationale' => 'Checked.', ...($decision === 'supersede' ? ['superseded_by' => $replacement] : [])];

    $made = $reviewer->post(Reviewed::path($incident, $reference), $body)->assertCreated();

    expect($made->json('assertion.disposition'))->toBe($disposition);
})->with([['accept', 'accepted'], ['dispute', 'disputed'], ['refute', 'refuted'], ['supersede', 'superseded']]);

it('names the replacing Assertion on a supersede and refuses a replacement on any other decision, itself, or a blank rationale', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$old, $oldRevision] = Reviewed::propose($incident, $api, []);
    [$new] = Reviewed::propose($incident, $api, []);
    $path = Reviewed::path($incident, $old);

    $reviewer->post($path, ['based_on' => $oldRevision, 'decision' => 'accept', 'rationale' => 'x', 'superseded_by' => $new])->assertUnprocessable();
    $reviewer->post($path, ['based_on' => $oldRevision, 'decision' => 'supersede', 'rationale' => 'x', 'superseded_by' => $old])->assertUnprocessable();
    $reviewer->post($path, ['based_on' => $oldRevision, 'decision' => 'supersede', 'rationale' => '   '])->assertUnprocessable();
    $made = $reviewer->post($path, ['based_on' => $oldRevision, 'decision' => 'supersede', 'rationale' => 'Reworded.', 'superseded_by' => $new])->assertCreated();

    expect($made->json('review.superseded_by'))->toBe($new);
});

it('refuses everyone but a Reviewer, including an Agent that somehow holds the Reviewer Role', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);

    Reviewed::review($api, $incident, $reference, $revision)->assertForbidden();
    Reviewed::review(Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident)), $incident, $reference, $revision)->assertForbidden();

    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent)->id;
    Reviewed::review(Agents::api($agent)->inRun($run)->idempotent('review-1'), $incident, $reference, $revision)->assertForbidden();

    Incidents::grant($agent, $incident, Role::Reviewer);
    Reviewed::review(Agents::api($agent)->inRun($run)->idempotent('review-2'), $incident, $reference, $revision)->assertForbidden()->assertJsonPath('code', 'assertion.agent_cannot_review');
    expect(Review::query()->count())->toBe(0);
});

it('lets a person review their own Assertion', function (): void {
    $incident = Incidents::create();
    $person = Incidents::holding(Role::Investigator, $incident);
    Incidents::grant($person, $incident, Role::Reviewer);
    $api = Api::as($person);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);

    Reviewed::review($api, $incident, $reference, $revision)->assertCreated()->assertJsonPath('assertion.disposition', 'accepted');
});

it('makes an accepted Assertion stale when it is revised, and reviewed again once the new Revision is reviewed', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $first] = Reviewed::propose($incident, $api, []);
    Reviewed::review($reviewer, $incident, $reference, $first)->assertCreated();

    $revised = $api->patch(Asserted::path($incident, "/{$reference}"), Asserted::body(Asserted::host(), ['based_on' => $first, 'statement' => 'Wider claim.', 'reason' => 'More known']))->assertOk();
    $second = Json::string($revised, 'revision.id');

    expect($revised->json('review_status'))->toBe('stale')->and($revised->json('disposition'))->toBe('accepted');
    Reviewed::review($reviewer, $incident, $reference, $first)->assertConflict()->assertJsonPath('current.revision.id', $second);
    Reviewed::review($reviewer, $incident, $reference, $second, 'dispute')->assertCreated()->assertJsonPath('assertion.review_status', 'reviewed')->assertJsonPath('assertion.disposition', 'disputed');
    expect(Json::rows($reviewer->get(Reviewed::path($incident, $reference))->assertOk(), 'data'))->toHaveCount(2);
});

it('treats repeating the latest Review as the same Review and refuses to review a withdrawn Assertion', function (): void {
    $incident = Incidents::create();
    $proposer = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($proposer);
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);

    $one = Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    $two = Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    expect($two->json('review.id'))->toBe($one->json('review.id'))->and(Review::query()->count())->toBe(1);

    $withdrawn = $api->post(Asserted::path($incident, "/{$reference}/withdraw"), ['based_on' => $revision, 'reason' => 'Mistaken'])->assertOk();
    expect($withdrawn->json('disposition'))->toBe('withdrawn');
    Reviewed::review($reviewer, $incident, $reference, Json::string($withdrawn, 'revision.id'))->assertConflict()->assertJsonPath('code', 'assertion.withdrawn');
});

it('makes a Review immutable', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    expect(fn () => DB::table('reviews')->update(['rationale' => 'changed']))->toThrow(QueryException::class);
    expect(fn () => DB::table('reviews')->delete())->toThrow(QueryException::class);
});

it('shows a Disposition as of an earlier time', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::at('09:00:00');
    [$reference, $revision] = Reviewed::propose($incident, $api, []);
    Reviewed::at('11:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    expect($api->get(Asserted::path($incident, "/{$reference}?as_of=2026-12-10T10:00:00Z"))->json('disposition'))->toBe('proposed')
        ->and($api->get(Asserted::path($incident, "/{$reference}?as_of=2026-12-10T12:00:00Z"))->json('disposition'))->toBe('accepted');
});

it('does not count a revised Assertion as accepted in lists or search until a Reviewer judges its current Revision', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [], ['statement' => 'Accepted then reworded.']);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    Reviewed::at('10:00:00');
    $api->patch(Asserted::path($incident, "/{$reference}"), Tests\Support\Reported::revision($revision, 'Reworded after review.'))->assertOk();

    $listed = static fn (array $query): array => Json::column($api->get(Asserted::path($incident).'?'.http_build_query($query))->assertOk(), 'reference', 'data');
    $searched = static fn (array $query): array => Tests\Support\Searched::references($api->get(Tests\Support\Searched::path(['kind' => 'assertion', 'incident' => $incident->reference, ...$query]))->assertOk());

    expect($listed(['disposition' => 'accepted']))->toBe([])
        ->and($listed(['review_status' => 'stale']))->toBe([$reference])
        ->and($searched(['disposition' => 'accepted']))->toBe([])
        ->and($searched(['review_status' => 'stale']))->toBe([$reference]);
});

it('refuses a supersede that names no replacing Assertion', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, []);

    $reviewer->post(Reviewed::path($incident, $reference), ['based_on' => $revision, 'decision' => 'supersede', 'rationale' => 'Replaced.'])->assertUnprocessable();
    expect(Review::query()->count())->toBe(0);
});
