<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Models\Principal;
use App\Observations\Observation;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Seconds to add to the times a Host's clock recorded, backed by Evidence (claim type clock_skew). One live row per
 * Host; replacing it tombstones the old one. Only an accepted Clock Skew shifts times.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $host_id
 * @property int $offset_seconds
 * @property string $note
 * @property ReviewState $review_state
 * @property-read Observation $host
 * @property-read Principal $author
 */
final class ClockSkew extends Record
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
        return [...parent::casts(), 'offset_seconds' => 'integer', 'review_state' => ReviewState::class];
    }

    /** "+3m12s", "-1h", "+45s". */
    public function label(): string
    {
        return self::labelFor($this->offset_seconds);
    }

    public static function labelFor(int $seconds): string
    {
        $rest = abs($seconds);
        $parts = [];
        foreach ([3600 => 'h', 60 => 'm', 1 => 's'] as $size => $unit) {
            $n = intdiv($rest, $size);
            $rest -= $n * $size;
            if ($n > 0) {
                $parts[] = $n.$unit;
            }
        }

        return ($seconds >= 0 ? '+' : '-').($parts === [] ? '0s' : implode('', $parts));
    }

    /** @return BelongsTo<Observation, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'host_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
