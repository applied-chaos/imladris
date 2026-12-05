<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionTarget;
use App\Observations\Kind;
use App\Records\ReviewState;

/** Targets of Courses of Action on the absorbed Observation point at the survivor instead; an action that already has the same target there just drops the duplicate. */
final class CourseOfActionTargetsParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'actions';
    }

    public function label(): string
    {
        return 'Courses of Action';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 75;
    }

    public function count(MergePair $pair): int
    {
        return count(array_unique(array_map(static fn (CourseOfActionTarget $l): string => $l->course_of_action_id, $this->links($pair))));
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $ids = array_map(static fn (CourseOfActionTarget $l): string => $l->course_of_action_id, $this->links($pair));
        $proposed = [];
        foreach (CourseOfAction::query()->with('author')->whereIn('id', $ids)->where('review_state', ReviewState::Proposed)->orderBy('code')->get() as $action) {
            $proposed[] = ['code' => $action->code, 'author' => $action->author];
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $moved = [];
        $dropped = [];
        foreach ($this->links($pair) as $link) {
            $twin = CourseOfActionTarget::query()->where('course_of_action_id', $link->course_of_action_id)->where('relation', $link->relation)->where('observation_id', $pair->survivor->id)->exists();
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
            $link = CourseOfActionTarget::query()->findOrFail($id);
            $link->change($link->version, ['observation_id' => $pair->absorbed->id], $pair->author);
        }
        foreach (self::ids($stored['dropped'] ?? []) as $id) {
            CourseOfActionTarget::withTrashed()->findOrFail($id)->forceFill(['deleted_at' => null, 'author_id' => $pair->author->id])->save();
        }
    }

    /** @return list<CourseOfActionTarget> */
    private function links(MergePair $pair): array
    {
        return array_values(CourseOfActionTarget::query()->where('observation_id', $pair->absorbed->id)->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
