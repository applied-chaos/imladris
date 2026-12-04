<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Records\ReviewState;
use App\Timeline\Event;
use App\Timeline\EventLink;

/** Events linked to the absorbed Observation link to the survivor instead; an Event that already links to the survivor just drops the duplicate link. */
final class EventLinksParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'events';
    }

    public function label(): string
    {
        return 'Events';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 70;
    }

    public function count(MergePair $pair): int
    {
        return count(array_unique(array_map(static fn (EventLink $l): string => $l->event_id, $this->links($pair))));
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $ids = array_map(static fn (EventLink $l): string => $l->event_id, $this->links($pair));
        $proposed = [];
        foreach (Event::query()->with('author')->whereIn('id', $ids)->where('review_state', ReviewState::Proposed)->orderBy('code')->get() as $event) {
            $proposed[] = ['code' => $event->code, 'author' => $event->author];
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $moved = [];
        $dropped = [];
        foreach ($this->links($pair) as $link) {
            $twin = EventLink::query()->where('event_id', $link->event_id)->where('observation_id', $pair->survivor->id)->exists();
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
            $link = EventLink::query()->findOrFail($id);
            $link->change($link->version, ['observation_id' => $pair->absorbed->id], $pair->author);
        }
        foreach (self::ids($stored['dropped'] ?? []) as $id) {
            EventLink::withTrashed()->findOrFail($id)->forceFill(['deleted_at' => null, 'author_id' => $pair->author->id])->save();
        }
    }

    /** @return list<EventLink> */
    private function links(MergePair $pair): array
    {
        return array_values(EventLink::query()->where('observation_id', $pair->absorbed->id)->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
