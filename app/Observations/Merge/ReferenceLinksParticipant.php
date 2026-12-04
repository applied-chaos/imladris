<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Records\ReviewState;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use Illuminate\Database\Eloquent\Collection;

/** Links to Reference Data follow a Threat Actor to the survivor; one the survivor already has (same type and item) is dropped. */
final class ReferenceLinksParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'reference_links';
    }

    public function label(): string
    {
        return 'Links to Reference Data';
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return [Kind::ThreatActor];
    }

    public function order(): int
    {
        return 50;
    }

    public function count(MergePair $pair): int
    {
        return count($this->plan($pair)['moving']);
    }

    public function collisions(MergePair $pair): array
    {
        $survivor = $this->heldBy($pair);
        $collisions = [];
        foreach ($this->plan($pair)['dropped'] as $link) {
            $collisions[] = ['absorbed' => $link->code, 'survivor' => $survivor["{$link->type->value}|{$link->reference_id}"]];
        }

        return $collisions;
    }

    public function proposed(MergePair $pair): array
    {
        $proposed = [];
        foreach ($this->plan($pair)['moving'] as $link) {
            if ($link->review_state === ReviewState::Proposed) {
                $proposed[] = ['code' => $link->code, 'author' => $link->author];
            }
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $plan = $this->plan($pair);
        foreach ($plan['moving'] as $link) {
            $link->change($link->version, ['source_id' => $pair->survivor->id], $pair->author);
        }
        foreach ($plan['dropped'] as $link) {
            $link->tombstone($link->version, $pair->author);
        }

        return [
            'moved' => array_map(static fn (ReferenceLink $l): string => $l->id, $plan['moving']),
            'dropped' => array_map(static fn (ReferenceLink $l): string => $l->id, $plan['dropped']),
        ];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach (self::ids($stored['moved'] ?? []) as $id) {
            $link = ReferenceLink::query()->findOrFail($id);
            $link->change($link->version, ['source_id' => $pair->absorbed->id], $pair->author);
        }
        foreach (self::ids($stored['dropped'] ?? []) as $id) {
            ReferenceLink::withTrashed()->findOrFail($id)->forceFill(['deleted_at' => null, 'author_id' => $pair->author->id])->save();
        }
    }

    /** @return array{moving: list<ReferenceLink>, dropped: list<ReferenceLink>} */
    private function plan(MergePair $pair): array
    {
        $held = $this->heldBy($pair);
        $moving = [];
        $dropped = [];
        foreach ($this->links($pair->absorbed->id) as $link) {
            if (isset($held["{$link->type->value}|{$link->reference_id}"])) {
                $dropped[] = $link;
            } else {
                $moving[] = $link;
            }
        }

        return ['moving' => $moving, 'dropped' => $dropped];
    }

    /** @return array<string, string> "type|reference id" to the survivor's link code */
    private function heldBy(MergePair $pair): array
    {
        $held = [];
        foreach ($this->links($pair->survivor->id) as $link) {
            $held["{$link->type->value}|{$link->reference_id}"] = $link->code;
        }

        return $held;
    }

    /** @return Collection<int, ReferenceLink> */
    private function links(string $observationId): Collection
    {
        return ReferenceLink::query()->with('author')->where('source_type', LinkSource::Observation)->where('source_id', $observationId)->orderBy('code')->get();
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
