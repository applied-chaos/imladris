<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Collection;

/** Relationships join the survivor in place of the absorbed Observation; ones the survivor already has, or that join the pair itself, are dropped. */
final class RelationshipsParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'relationships';
    }

    public function label(): string
    {
        return 'Relationships';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 10;
    }

    public function count(MergePair $pair): int
    {
        return count($this->plan($pair)['moving']);
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $proposed = [];
        foreach ($this->plan($pair)['moving'] as $relationship) {
            if ($relationship->review_state === ReviewState::Proposed) {
                $proposed[] = ['code' => $relationship->code, 'author' => $relationship->author];
            }
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $plan = $this->plan($pair);
        $moved = [];
        foreach ($plan['moving'] as $relationship) {
            $end = $relationship->source_id === $pair->absorbed->id ? 'source' : 'target';
            $relationship->change($relationship->version, ["{$end}_id" => $pair->survivor->id], $pair->author);
            $moved[] = ['id' => $relationship->id, 'end' => $end];
        }
        foreach ($plan['dropped'] as $relationship) {
            $relationship->tombstone($relationship->version, $pair->author);
        }

        return ['moved' => $moved, 'dropped' => array_map(static fn (Relationship $r): string => $r->id, $plan['dropped'])];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach (self::list($stored['moved'] ?? []) as $item) {
            $relationship = Relationship::query()->findOrFail(self::string($item['id'] ?? null));
            $end = ($item['end'] ?? null) === 'source' ? 'source' : 'target';
            $relationship->change($relationship->version, ["{$end}_id" => $pair->absorbed->id], $pair->author);
        }
        foreach (self::ids($stored['dropped'] ?? []) as $id) {
            $relationship = Relationship::withTrashed()->findOrFail($id);
            $relationship->forceFill(['deleted_at' => null, 'author_id' => $pair->author->id])->save();
        }
    }

    /** @return Collection<int, Relationship> */
    public static function touching(Observation $observation): Collection
    {
        return Relationship::query()->with('author')
            ->where(static fn ($q) => $q->where('source_id', $observation->id)->orWhere('target_id', $observation->id))
            ->orderBy('code')->get();
    }

    /** @return array{moving: list<Relationship>, dropped: list<Relationship>} */
    public function plan(MergePair $pair): array
    {
        $have = [];
        foreach (self::touching($pair->survivor) as $relationship) {
            $have["{$relationship->type}|{$relationship->source_id}|{$relationship->target_id}"] = true;
        }

        $moving = [];
        $dropped = [];
        foreach (self::touching($pair->absorbed) as $relationship) {
            $source = $relationship->source_id === $pair->absorbed->id ? $pair->survivor->id : $relationship->source_id;
            $target = $relationship->target_id === $pair->absorbed->id ? $pair->survivor->id : $relationship->target_id;
            $edge = "{$relationship->type}|{$source}|{$target}";
            $joinsPair = in_array($relationship->source_id, [$pair->absorbed->id, $pair->survivor->id], true)
                && in_array($relationship->target_id, [$pair->absorbed->id, $pair->survivor->id], true);
            if ($joinsPair || isset($have[$edge])) {
                $dropped[] = $relationship;
            } else {
                $have[$edge] = true;
                $moving[] = $relationship;
            }
        }

        return ['moving' => $moving, 'dropped' => $dropped];
    }

    /** @return list<array<mixed>> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
