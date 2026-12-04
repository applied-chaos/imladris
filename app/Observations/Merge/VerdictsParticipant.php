<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;
use App\Observations\Verdict;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Collection;

/** Verdicts on the absorbed Observation are about the survivor now; their Citations stay with them. */
final class VerdictsParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'verdicts';
    }

    public function label(): string
    {
        return 'Verdicts';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 40;
    }

    public function count(MergePair $pair): int
    {
        return $this->onAbsorbed($pair)->count();
    }

    public function collisions(MergePair $pair): array
    {
        return [];
    }

    public function proposed(MergePair $pair): array
    {
        $proposed = [];
        foreach ($this->onAbsorbed($pair) as $verdict) {
            if ($verdict->review_state === ReviewState::Proposed) {
                $proposed[] = ['code' => $verdict->code, 'author' => $verdict->author];
            }
        }

        return $proposed;
    }

    public function move(MergePair $pair): array
    {
        $moved = [];
        foreach ($this->onAbsorbed($pair) as $verdict) {
            $verdict->change($verdict->version, ['observation_id' => $pair->survivor->id], $pair->author);
            $moved[] = $verdict->id;
        }

        return $moved;
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach ($stored as $id) {
            if (is_string($id)) {
                $verdict = Verdict::query()->findOrFail($id);
                $verdict->change($verdict->version, ['observation_id' => $pair->absorbed->id], $pair->author);
            }
        }
    }

    /** @return Collection<int, Verdict> */
    private function onAbsorbed(MergePair $pair): Collection
    {
        return Verdict::query()->with('author')->where('observation_id', $pair->absorbed->id)->orderBy('code')->get();
    }
}
