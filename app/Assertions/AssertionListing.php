<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Incidents\Incident;
use App\Reviews\Disposition;
use App\Reviews\ReviewStates;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** The query behind an Incident's Assertion list. With `$asOf`, every filter reads the Revision in force then. */
final class AssertionListing
{
    /** @return Builder<Assertion> */
    public static function query(Incident $incident, ?AssertionType $type, ?bool $withdrawn, ?Disposition $disposition, ?ReviewStatus $status, ?CarbonImmutable $asOf): Builder
    {
        $query = Assertion::query()->with('incident')->where('incident_id', $incident->id)->orderBy('reference_number');
        if ($disposition !== null || $status !== null) {
            $query->whereIn('id', (new ReviewStates)->assertionIds($incident, $disposition, $status, $asOf));
        }
        if ($asOf === null) {
            $type === null || $query->where('type', $type->value);
            $withdrawn === null || $query->where('withdrawn', $withdrawn);

            return $query;
        }

        $query->where('created_at', '<=', $asOf);
        if ($type !== null || $withdrawn !== null) {
            $then = AssertionRevision::query()->asOf($asOf)->select('record_id');
            $type === null || $then->whereRaw("payload->>'type' = ?", [$type->value]);
            $withdrawn === null || $then->whereRaw("coalesce((payload->>'withdrawn')::boolean, false) = ?", [$withdrawn]);
            $query->whereIn('id', $then);
        }

        return $query;
    }

    /**
     * The Incident's Assertions with these ids, by reference.
     *
     * @param  list<string>  $ids
     * @return Builder<Assertion>
     */
    public static function among(Incident $incident, array $ids): Builder
    {
        return Assertion::query()->with('incident')->where('incident_id', $incident->id)->whereIn('id', $ids)->orderBy('reference_number');
    }
}
