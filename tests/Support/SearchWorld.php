<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;

/**
 * Two Incidents `a` (the callers read it) and `b` (they do not), each holding a record of every searchable kind that says
 * `zebra`, plus Restricted Evidence and a Restricted Observation in `a` that only an Investigator or Reviewer may read.
 */
final readonly class SearchWorld
{
    public function __construct(
        public Incident $a,
        public Incident $b,
        public Principal $owner,
        public Entity $host,
        public string $bObservation,
        public string $bAssertion,
        public string $bAction,
        public string $bEvidence,
        public string $aObservation,
        public string $aAssertion,
        public string $restricted,
        public string $restrictedEvidence,
    ) {}

    public static function build(): self
    {
        $a = Incidents::create('A');
        $b = Incidents::create('B');
        $owner = Incidents::holding(Role::Investigator, $a);
        Incidents::grant($owner, $b, Role::Investigator);
        $host = Asserted::host($owner);

        return new self(
            $a, $b, $owner, $host,
            Searched::observation($b, $owner, 'Zebra login at B'),
            Timelined::assertion($b, $owner, $host, null, null, ['statement' => 'Zebra claim at B']),
            Timelined::action($b, $owner, $host, null, null, ['summary' => 'Zebra contain at B']),
            Observed::evidence($b, by: $owner, overrides: ['original_path' => '/zebra-b.log'])->reference,
            Searched::observation($a, $owner, 'Zebra login at A'),
            Timelined::assertion($a, $owner, $host, null, null, ['statement' => 'Zebra claim at A']),
            Searched::observation($a, $owner, 'Zebra secret summary', ['event' => Observed::authentication('quokka-svc', '192.0.2.77'), 'source_fields' => ['raw' => 'okapi-token']], ['sensitivity' => 'restricted', 'original_path' => '/restricted-zebra.log']),
            Observed::evidence($a, 'secret bytes', $owner, ['sensitivity' => 'restricted', 'original_path' => '/restricted-zebra.log'])->reference,
        );
    }

    /** @return list<string> references of the Standard Evidence Items of `a` whose path says zebra */
    public function zebraEvidenceOfA(): array
    {
        return array_values(EvidenceItem::query()->where('incident_id', $this->a->id)->where('original_path', 'like', '%zebra%')->where('sensitivity', 'standard')->get()->map(static fn (EvidenceItem $item): string => $item->reference)->all());
    }
}
