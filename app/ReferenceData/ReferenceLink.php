<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Findings\Finding;
use App\Models\Principal;
use App\Observations\Observation;
use App\Records\Record;
use App\Records\ReviewState;
use App\Timeline\Event;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Incident's claim that a Threat Actor is `attributed-to` an Intrusion Set or that a Threat Actor, Event or Finding `uses` an Attack Pattern or `targets` a Vulnerability. The source is polymorphic, so it has no foreign key.
 *
 * @property string $incident_id
 * @property string $code
 * @property LinkType $type
 * @property LinkSource $source_type
 * @property string $source_id
 * @property string $reference_id
 * @property int|null $confidence
 * @property string $description
 * @property ReviewState $review_state
 * @property-read ReferenceItem $reference
 * @property-read Observation $observation  when the source is an Observation
 * @property-read Event $event  when the source is an Event
 * @property-read Finding $finding  when the source is a Finding
 * @property-read Principal $author
 */
final class ReferenceLink extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function auditCode(): string
    {
        return $this->code;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'type' => LinkType::class, 'source_type' => LinkSource::class, 'confidence' => 'integer', 'review_state' => ReviewState::class];
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'reference_id');
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'source_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'source_id');
    }

    /** @return BelongsTo<Finding, $this> */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class, 'source_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
