<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Tags\Taggable;
use App\Tags\TagUse;

/** The survivor takes every Tag the absorbed Observation carries; the absorbed row keeps its own uses, and reversing removes only the uses added. */
final class TagsParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'tags';
    }

    public function label(): string
    {
        return 'Tags';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 90;
    }

    public function count(MergePair $pair): int
    {
        return count($this->missing($pair));
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        return [];
    }

    public function move(MergePair $pair): array
    {
        $added = [];
        foreach ($this->missing($pair) as $tagId) {
            $use = new TagUse([
                'incident_id' => $pair->incident->id,
                'tag_id' => $tagId,
                'taggable_type' => Taggable::Observation,
                'taggable_id' => $pair->survivor->id,
                'author_id' => $pair->author->id,
            ]);
            $use->recordCode = $pair->survivor->code;
            $use->save();
            $added[] = $use->id;
        }

        return ['added' => $added];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        $ids = is_array($stored['added'] ?? null) ? array_values(array_filter($stored['added'], is_string(...))) : [];
        foreach (TagUse::query()->whereIn('id', $ids)->lockForUpdate()->get() as $use) {
            $use->recordCode = $pair->survivor->code;
            $use->tombstone($use->version, $pair->author);
        }
    }

    /** @return list<string> ids of Tags on the absorbed Observation that the survivor lacks */
    private function missing(MergePair $pair): array
    {
        $has = TagUse::query()->where('taggable_type', Taggable::Observation)->where('taggable_id', $pair->survivor->id)->pluck('tag_id')->all();

        $missing = [];
        foreach (TagUse::query()->where('taggable_type', Taggable::Observation)->where('taggable_id', $pair->absorbed->id)
            ->whereNotIn('tag_id', $has)->orderBy('created_at')->orderBy('id')->get() as $use) {
            $missing[] = $use->tag_id;
        }

        return $missing;
    }
}
