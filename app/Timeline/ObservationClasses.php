<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Observations\Observation;
use App\Ocsf\Vendor;
use Illuminate\Database\Eloquent\Builder;

/**
 * What an Observation filter by `track` and/or `type` admits, so the database can narrow before PHP presents anything.
 * An Observation with a stored track sits on it; one without sits where its OCSF category puts it.
 */
final readonly class ObservationClasses
{
    /**
     * @param  list<int>  $typeUids
     * @param  list<int>  $trackUids
     */
    private function __construct(private ?string $type, private array $typeUids, private ?Track $track, private array $trackUids) {}

    /** Null when neither filter narrows. `other` Observations (no class, or one outside the vendored schema) are Attacker activity by category. */
    public static function for(?Track $track, ?string $type): ?self
    {
        if ($track === null && $type === null) {
            return null;
        }
        $typeUids = [];
        $trackUids = [];
        foreach (Vendor::classes() as $uid => $class) {
            $class->name === $type && $typeUids[] = $uid;
            $track !== null && TrackMap::byCategory($class) === $track && $trackUids[] = $uid;
        }

        return new self($type, $typeUids, $track, $trackUids);
    }

    /** @param Builder<Observation> $query */
    public function narrow(Builder $query): void
    {
        $this->type === null || $query->where(fn (Builder $any) => self::classIn($any, $this->typeUids, $this->type === 'other'));
        $track = $this->track;
        $track === null || $query->where(function (Builder $any) use ($track): void {
            $any->where('observations.track', $track->value)
                ->orWhere(fn (Builder $byCategory) => self::classIn($byCategory->whereNull('observations.track'), $this->trackUids, $track === Track::Attacker));
        });
    }

    /**
     * @param  Builder<Observation>  $query
     * @param  list<int>  $uids
     */
    private static function classIn(Builder $query, array $uids, bool $unclassified): void
    {
        $query->where(function (Builder $any) use ($uids, $unclassified): void {
            $any->whereIn('observations.class_uid', $uids);
            $unclassified && $any->orWhereNull('observations.class_uid')->orWhereNotIn('observations.class_uid', array_keys(Vendor::classes()));
        });
    }
}
