<?php

declare(strict_types=1);

namespace App\Observations;

use App\Evidence\EvidenceVisibility;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which Observations one Principal may see, across every Incident: those of Incidents where they hold `observation.read`
 * (every Role that holds it also reads original Evidence). The content of an Observation that cites a Restricted Item they may
 * not read is withheld. Built per request; never keep one in a singleton.
 */
final class ObservationVisibility
{
    /** @var array<string, EvidenceVisibility> */
    private array $evidence = [];

    /** @param list<Incident> $readable */
    private function __construct(private readonly Principal $principal, private readonly array $readable) {}

    public static function of(Principal $principal): self
    {
        $standing = Standing::of($principal);
        $readable = Incident::query()->visibleTo($principal)->get()->filter(static fn (Incident $incident): bool => $standing->can(Capability::ObservationRead, $incident))->values()->all();
        assert(array_is_list($readable));

        return new self($principal, $readable);
    }

    /**
     * @param  Builder<Observation>  $query
     * @return Builder<Observation>
     */
    public function scope(Builder $query): Builder
    {
        return $query->whereIn('observations.incident_id', array_map(static fn (Incident $incident): string => $incident->id, $this->readable));
    }

    public function evidenceFor(Incident $incident): EvidenceVisibility
    {
        return $this->evidence[$incident->id] ??= EvidenceVisibility::of($this->principal, $incident);
    }

    /** Whether the Principal may read what the Observation says: every Evidence Item it cites must be readable by them. */
    public function mayReadContent(Observation $observation): bool
    {
        $visibility = $this->evidenceFor($observation->incident);

        return $observation->citations->every(static fn (ObservationEvidence $citation): bool => $visibility->canReadBytes($citation->item));
    }
}
