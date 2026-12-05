<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Indicators\Indicator;
use App\Indicators\IndicatorLink;
use App\Observations\Kind;
use App\Records\ReviewState;

/** Based-on and indicates links of Indicators on the absorbed Observation point at the survivor instead; an Indicator that already has the same link there just drops the duplicate. */
final class IndicatorLinksParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'indicators';
    }

    public function label(): string
    {
        return 'Indicators';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 76;
    }

    public function count(MergePair $pair): int
    {
        return count(array_unique(array_map(static fn (IndicatorLink $l): string => $l->indicator_id, $this->links($pair))));
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $ids = array_map(static fn (IndicatorLink $l): string => $l->indicator_id, $this->links($pair));
        $proposed = [];
        foreach (Indicator::query()->with('author')->whereIn('id', $ids)->where('review_state', ReviewState::Proposed)->orderBy('code')->get() as $indicator) {
            $proposed[] = ['code' => $indicator->code, 'author' => $indicator->author];
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $moved = [];
        $dropped = [];
        foreach ($this->links($pair) as $link) {
            $twin = IndicatorLink::query()->where('indicator_id', $link->indicator_id)->where('relation', $link->relation)->where('observation_id', $pair->survivor->id)->exists();
            if ($twin) {
                $link->tombstone($link->version, $pair->author);
                $dropped[] = $link->id;
            } else {
                $link->change($link->version, ['observation_id' => $pair->survivor->id], $pair->author);
                $moved[] = $link->id;
            }
        }

        return ['moved' => $moved, 'dropped' => $dropped];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach (self::ids($stored['moved'] ?? []) as $id) {
            $link = IndicatorLink::query()->findOrFail($id);
            $link->change($link->version, ['observation_id' => $pair->absorbed->id], $pair->author);
        }
        foreach (self::ids($stored['dropped'] ?? []) as $id) {
            IndicatorLink::withTrashed()->findOrFail($id)->forceFill(['deleted_at' => null, 'author_id' => $pair->author->id])->save();
        }
    }

    /** @return list<IndicatorLink> */
    private function links(MergePair $pair): array
    {
        return array_values(IndicatorLink::query()->where('observation_id', $pair->absorbed->id)->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
