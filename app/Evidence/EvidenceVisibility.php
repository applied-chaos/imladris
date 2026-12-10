<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Database\Eloquent\Builder;

/** What one Principal may see of an Incident's Evidence: Derived only with `evidence.read_derived`, bytes of Restricted Items only with `evidence.read_restricted`. Built per request; never keep one in a singleton. */
final readonly class EvidenceVisibility
{
    private function __construct(private bool $originals, private bool $restricted) {}

    public static function of(Principal $principal, Incident $incident): self
    {
        return self::within(Standing::of($principal), $incident);
    }

    /** As `of`, for a caller that already built the Principal's Standing this request. */
    public static function within(Standing $standing, Incident $incident): self
    {
        return new self($standing->can(Capability::EvidenceRead, $incident), $standing->can(Capability::EvidenceReadRestricted, $incident));
    }

    /**
     * @param  Builder<EvidenceItem>  $query
     * @return Builder<EvidenceItem>
     */
    public function scope(Builder $query): Builder
    {
        return $this->originals ? $query : $query->whereNotNull('derived_from_evidence_item_id');
    }

    /** Whether original (not only Derived) Evidence is visible, which is what `scope` keys on. */
    public function seesOriginals(): bool
    {
        return $this->originals;
    }

    public function readsRestricted(): bool
    {
        return $this->restricted;
    }

    public function canSee(EvidenceItem $item): bool
    {
        return $this->originals || $item->isDerived();
    }

    /** Whether the Principal may see the Item's path, collector, source URI and digests: a digest confirms guessed content. */
    public function canReadMetadata(EvidenceItem $item): bool
    {
        return $this->canSee($item) && ($item->sensitivity === Sensitivity::Standard || $this->restricted);
    }

    /** Whether the Principal may read the Item's bytes, once stored. */
    public function canReadBytes(EvidenceItem $item): bool
    {
        return $this->canSee($item) && ($item->sensitivity === Sensitivity::Standard || $this->restricted);
    }
}
