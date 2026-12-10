<?php

declare(strict_types=1);

use App\Incidents\IncidentOwnership;
use App\Incidents\OwnedTable;
use App\Incidents\Role;
use App\Models\Principal;
use App\Redactions\RedactionReview;
use App\Support\Scalar;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Purged;
use Tests\Support\Reviewed;

beforeEach(function (): void {
    Reviewed::at('09:00');
});

function redactionAdmin(): Principal
{
    return Principal::factory()->admin()->create();
}

it('queues the Assertions and Published Reports that rest on a purged Observation for redaction review, and leaves their statements readable', function (): void {
    $world = Purged::world();
    $investigator = Api::as($world->investigator);
    $statement = Json::string($investigator->get("/api/v1/incidents/{$world->incident->reference}/assertions/{$world->assertion}"), 'revision.statement');

    $purge = Purged::purge(redactionAdmin(), $world->observation->reference);

    $open = Json::rows($investigator->get("/api/v1/incidents/{$world->incident->reference}/redaction-reviews?open=1")->assertOk(), 'data');
    expect(array_column($open, 'subject_reference'))->toContain($world->assertion)
        ->and(array_column($open, 'subject_type'))->toEqualCanonicalizing(['assertion', 'published_report'])
        ->and(array_unique(array_map(Scalar::string(...), array_column($open, 'purged_reference'))))->toBe([$world->observation->reference])
        ->and($open[0]['cleared_at'])->toBeNull();
    expect(Json::string($investigator->get("/api/v1/incidents/{$world->incident->reference}/assertions/{$world->assertion}"), 'revision.statement'))->toBe($statement)
        ->and(DB::table('redaction_reviews')->where('purge_id', $purge)->count())->toBe(2);

    Purged::run($purge);
    expect(DB::table('redaction_reviews')->count())->toBe(2);
});

it('queues them for a purged Evidence Item too, and for nothing when nothing rests on it', function (): void {
    $world = Purged::world();

    Purged::purge(redactionAdmin(), $world->derived->reference);
    expect(RedactionReview::query()->count())->toBe(0);

    Purged::purge(redactionAdmin(), $world->item->reference);

    expect(RedactionReview::query()->where('incident_id', $world->incident->id)->where('subject_type', 'assertion')->pluck('subject_reference')->all())->toBe([$world->assertion]);
});

it('lets a Reviewer clear a redaction review with a note, once, and nobody else', function (): void {
    $world = Purged::world();
    Purged::purge(redactionAdmin(), $world->observation->reference);
    $review = RedactionReview::query()->where('subject_type', 'assertion')->firstOrFail();
    $path = "/api/v1/incidents/{$world->incident->reference}/redaction-reviews/{$review->id}/clear";
    $person = Incidents::holding(Role::Reviewer, $world->incident);
    $reviewer = Api::as($person);

    Api::as($world->investigator)->post($path, ['note' => 'Looks fine'])->assertForbidden();
    $reviewer->post($path, [])->assertUnprocessable();
    $cleared = $reviewer->post($path, ['note' => 'Statement does not quote the purged content.'])->assertOk();
    expect($cleared->json('cleared_by'))->toBe($person->username)->and($cleared->json('note'))->toBe('Statement does not quote the purged content.');
    $again = $reviewer->post($path, ['note' => 'Second thoughts'])->assertOk();
    expect($again->json('note'))->toBe('Statement does not quote the purged content.')
        ->and($again->json('version'))->toBe($cleared->json('version'));
    expect(array_column(Json::rows(Api::as($world->investigator)->get("/api/v1/incidents/{$world->incident->reference}/redaction-reviews?open=1"), 'data'), 'subject_type'))->toBe(['published_report']);
});

it('never lets an Agent clear a redaction review, even holding a Reviewer grant', function (): void {
    $world = Purged::world();
    Purged::purge(redactionAdmin(), $world->observation->reference);
    $review = RedactionReview::query()->firstOrFail();
    $agent = Agents::create();
    Incidents::grant($agent, $world->incident, Role::Reviewer);
    $api = Agents::api($agent)->inRun(Agents::openRun($agent)->id);

    $api->idempotent('c1')->post("/api/v1/incidents/{$world->incident->reference}/redaction-reviews/{$review->id}/clear", ['note' => 'x'])->assertForbidden();
});

it('deletes redaction reviews with the Incident they belong to', function (): void {
    $world = Purged::world();
    $admin = redactionAdmin();
    Purged::purge($admin, $world->observation->reference);
    expect(RedactionReview::query()->where('incident_id', $world->incident->id)->count())->toBeGreaterThan(0);

    Purged::purge($admin, $world->incident->reference);

    $owned = collect(IncidentOwnership::tables())->firstWhere('table', 'redaction_reviews');
    assert($owned instanceof OwnedTable);
    expect($owned->idsFor([$world->incident->id])->count())->toBe(0);
});
