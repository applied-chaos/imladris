<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Observations\Observation;
use App\Ocsf\Vendor;
use Illuminate\Database\Eloquent\Builder;

/** The OCSF classes an Observation filter by `track` and/or `type` admits, so the database can narrow before PHP presents anything. */
final readonly class ObservationClasses
{
    /** @param list<int> $uids */
    private function __construct(private array $uids, private bool $unclassified) {}

    /** Null when neither filter narrows. `other` Observations (no class, or one outside the vendored schema) are Attacker activity. */
    public static function for(?Track $track, ?string $type): ?self
    {
        if ($track === null && $type === null) {
            return null;
        }
        $uids = [];
        foreach (Vendor::classes() as $uid => $class) {
            if (($type === null || $class->name === $type) && ($track === null || TrackMap::observation($class) === $track)) {
                $uids[] = $uid;
            }
        }

        return new self($uids, ($type === null || $type === 'other') && ($track === null || $track === Track::Attacker));
    }

    /** @param Builder<Observation> $query */
    public function narrow(Builder $query): void
    {
        $query->where(function (Builder $any): void {
            $any->whereIn('observations.class_uid', $this->uids);
            $this->unclassified && $any->orWhereNull('observations.class_uid')->orWhereNotIn('observations.class_uid', array_keys(Vendor::classes()));
        });
    }
}
