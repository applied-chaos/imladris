<?php

declare(strict_types=1);

namespace App\Web;

use App\Incidents\Incident;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;

/** Claims have no page of their own: a code opens the page of the record the claim hangs off, anchored at the claim. */
final class ClaimPages
{
    public static function isClaimCode(string $code): bool
    {
        return preg_match('/^(RL|VD|LK)-\d+$/', $code) === 1;
    }

    public function pathFor(Incident $incident, string $code): ?string
    {
        $base = "/incidents/{$incident->code}";
        $where = ['incident_id' => $incident->id, 'code' => $code];

        return match (substr($code, 0, 2)) {
            'RL' => ($r = Relationship::query()->where($where)->first()) instanceof Relationship ? "{$base}/observations/{$r->source->code}?focus={$code}" : null,
            'VD' => ($v = Verdict::query()->where($where)->first()) instanceof Verdict ? "{$base}/observations/{$v->observation->code}?focus={$code}" : null,
            'LK' => ($l = ReferenceLink::query()->where($where)->first()) instanceof ReferenceLink ? $this->linkPath($base, $l) : null,
            default => null,
        };
    }

    private function linkPath(string $base, ReferenceLink $link): string
    {
        return match ($link->source_type) {
            LinkSource::Observation => "{$base}/observations/{$link->observation->code}?focus={$link->code}",
            LinkSource::Finding => "{$base}/findings/{$link->finding->code}?focus={$link->code}",
            LinkSource::Event => "{$base}/timeline?text={$link->event->code}",
        };
    }
}
