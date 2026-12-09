<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Data\AssertionAffectData;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\Retraction;

/**
 * Finds what under an Assertion Revision has been retracted or clock-skew corrected, by following its links (ADR 0041): its
 * Observations, and those of Assertions it cites, transitively. Nothing is stored, so a later retraction shows at once and an
 * earlier Revision's answer is what holds now. Per request; never a singleton (it caches skew corrections).
 */
final class AssertionAffects
{
    private readonly SkewLookup $skew;

    public function __construct()
    {
        $this->skew = new SkewLookup;
    }

    /** @return list<AssertionAffectData> */
    public function for(AssertionPayload $payload): array
    {
        /** @var array<string, string|null> $observations observation id => reference of the Assertion it was reached through */
        $observations = [];
        $seen = [];
        $frontier = [[$payload, null]];
        while ($frontier !== []) {
            [$current, $via] = array_pop($frontier);
            foreach ($current->links as $link) {
                if ($link->observationId !== null) {
                    $observations[$link->observationId] ??= $via;
                } elseif ($link->assertionId !== null && ! isset($seen[$link->assertionId])) {
                    $seen[$link->assertionId] = true;
                    $head = Assertion::query()->find($link->assertionId);
                    $revision = $head === null ? null : AssertionRevision::query()->find($head->current_revision_id);
                    $revision === null || $frontier[] = [$revision->typed(), $via ?? $head->reference];
                }
            }
        }
        if ($observations === []) {
            return [];
        }

        $affected = [];
        $found = Observation::query()->whereIn('id', array_keys($observations))->with(['retraction', 'citations', 'links.entity'])->orderBy('reference_number')->get();
        foreach ($found as $observation) {
            $via = $observations[$observation->id];
            if ($observation->retraction instanceof Retraction) {
                $affected[] = new AssertionAffectData(AffectCause::Retracted, $observation->reference, $via, $observation->retraction->reason);
            }
            $correction = $this->skew->for($observation)->correction;
            if ($correction !== null) {
                $affected[] = new AssertionAffectData(AffectCause::SkewCorrected, $observation->reference, $via, "Time shifted by {$correction->offset_seconds} seconds: {$correction->rationale}");
            }
        }

        return $affected;
    }
}
