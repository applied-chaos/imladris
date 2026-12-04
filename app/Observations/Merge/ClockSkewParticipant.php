<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Timeline\ClockSkew;

/** A Host's Clock Skew follows the survivor unless the survivor has its own, in which case the survivor's stands and the absorbed Host's stays with it. */
final class ClockSkewParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'clock_skews';
    }

    public function label(): string
    {
        return 'Clock Skews';
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return [Kind::Host];
    }

    public function order(): int
    {
        return 75;
    }

    public function count(MergePair $pair): int
    {
        return $this->moving($pair) === null ? 0 : 1;
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $skew = $this->moving($pair);

        return $skew === null || $skew->review_state->value !== 'proposed' ? [] : [['code' => $skew->code, 'author' => $skew->author]];
    }

    public function move(MergePair $pair): array
    {
        $skew = $this->moving($pair);
        if ($skew === null) {
            return [];
        }
        $skew->change($skew->version, ['host_id' => $pair->survivor->id], $pair->author);

        return ['moved' => $skew->id];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        if (is_string($stored['moved'] ?? null)) {
            $skew = ClockSkew::query()->findOrFail($stored['moved']);
            $skew->change($skew->version, ['host_id' => $pair->absorbed->id], $pair->author);
        }
    }

    private function moving(MergePair $pair): ?ClockSkew
    {
        if (ClockSkew::query()->where('host_id', $pair->survivor->id)->exists()) {
            return null;
        }

        return ClockSkew::query()->with('author')->where('host_id', $pair->absorbed->id)->first();
    }
}
