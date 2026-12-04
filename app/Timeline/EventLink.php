<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Observations\Observation;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Event's link to an Observation it involves (a Host, a User Account, a Threat Actor and so on).
 *
 * @property string $incident_id
 * @property string $event_id
 * @property string $observation_id
 * @property-read Observation $observation
 */
final class EventLink extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }
}
