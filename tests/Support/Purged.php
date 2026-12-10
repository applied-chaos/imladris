<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Evidence\EvidenceAccessEntry;
use App\Evidence\EvidenceItem;
use App\Evidence\ObjectStore;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Observation;
use App\Purges\Purges;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** An Incident holding one of everything Purge must visit, built through the API, plus a second Incident that must come out untouched. */
final class Purged
{
    private function __construct(
        public readonly Incident $incident,
        public readonly Principal $investigator,
        public readonly Entity $host,
        public readonly EvidenceItem $item,
        public readonly EvidenceItem $derived,
        public readonly Observation $observation,
        public readonly string $assertion,
        public readonly Incident $other,
        public readonly Observation $otherObservation,
    ) {}

    public static function world(): self
    {
        $incident = Incidents::create(title: 'Disk image of the wrong laptop');
        $investigator = Incidents::holding(Role::Investigator, $incident);
        $api = Api::as($investigator);
        $host = Asserted::host($investigator);

        $item = Observed::evidence($incident, "image bytes\nsecond line\n", $investigator, ['original_path' => '/evidence/laptop.img']);
        $derived = Observed::evidence($incident, "extracted mailbox\n", $investigator, ['derived_from' => $item->reference, 'original_path' => '/evidence/mailbox.pst']);
        $observation = Observation::query()->findOrFail(Json::string($api->post(Observed::path($incident), Observed::body($item, ['entities' => [['entity' => $host->reference, 'role' => 'source']]]))->assertCreated(), 'observation.id'));
        $second = Json::string($api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('second')]))->assertCreated(), 'observation.reference');
        $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran fast'])->assertCreated();
        $api->post(Observed::path($incident, "/{$second}/retraction"), ['reason' => 'misread'])->assertCreated();

        EvidenceAccessEntry::query()->create(['evidence_item_id' => $item->id, 'principal_id' => $investigator->id, 'requested' => 'bytes=0-9', 'served' => 'bytes 0-9/24', 'bytes_served' => 10, 'occurred_at' => now()]);

        [$assertion, $revision] = Reviewed::propose($incident, $api, [Asserted::supports($observation)], [
            'subject' => ['kind' => 'entity', 'id' => $host->reference],
            'assessment' => ['confidence' => 'medium', 'rationale' => 'One log source.', 'method' => 'model'],
        ]);
        [$reviewer] = Reviewed::reviewer($incident);
        Reviewed::review($reviewer, $incident, $assertion, $revision)->assertCreated();

        $api->post(Acted::path($incident), Acted::body($host, ['supporting_observations' => [$observation->reference]]))->assertCreated();
        $investigation = $api->post(Investigated::path($incident), Investigated::body($host))->assertCreated();
        $api->post(Investigated::of($incident, $investigation, '/links'), ['kind' => 'assertion', 'assertion' => $assertion])->assertCreated();
        $api->post(Investigated::of($incident, $investigation, '/questions'), ['question' => 'Whose laptop was it?'])->assertCreated();
        Reported::reviewer($incident)->post(Reported::publishPath($incident), [])->assertCreated();
        $vulnerability = Vulnerable::register(Api::as(Estate::person()));
        Vulnerable::instance($incident, $api, $vulnerability, $host);

        $other = Incidents::create(title: 'Unrelated');
        $otherInvestigator = Incidents::holding(Role::Investigator, $other);
        $otherObservation = Asserted::observation($other, $otherInvestigator, 'someone-else');

        return new self($incident, $investigator, $host, $item->refresh(), $derived->refresh(), $observation, $assertion, $other, $otherObservation);
    }

    public static function store(): FakeObjectStore
    {
        // Typed as the interface so Larastan does not narrow to whatever the local .env binds.
        /** @var ObjectStore $store */
        $store = app(ObjectStore::class);
        if (! $store instanceof FakeObjectStore) {
            throw new RuntimeException('The fake object store is not installed.');
        }

        return $store;
    }

    /** @return TestResponse<Response> */
    public static function ask(Principal $by, string $subject, string $reason = 'Out of scope: personal data, legal ref 2026-114', ?string $confirm = null)
    {
        return Api::as($by)->post('/api/v1/purges', ['subject' => $subject, 'reason' => $reason, 'confirm' => $confirm ?? $subject]);
    }

    /** Runs the queued job the way Horizon would. */
    public static function run(string $purgeId): void
    {
        app(Purges::class)->run($purgeId);
    }

    /** Asks and runs: the Purge's id. */
    public static function purge(Principal $by, string $subject, string $reason = 'Out of scope: personal data, legal ref 2026-114'): string
    {
        $id = Json::string(self::ask($by, $subject, $reason)->assertStatus(202), 'id');
        self::run($id);

        return $id;
    }
}
