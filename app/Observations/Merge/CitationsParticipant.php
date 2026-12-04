<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Observations\Kind;
use Illuminate\Database\Eloquent\Collection;

/** Citations on the absorbed Observation itself follow it; those on moving Relationships travel with their Relationship. */
final class CitationsParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'citations';
    }

    public function label(): string
    {
        return 'Citations';
    }

    /** @return list<Kind>|null */
    public function kinds(): ?array
    {
        return null;
    }

    public function order(): int
    {
        return 60;
    }

    public function count(MergePair $pair): int
    {
        $moving = array_map(static fn ($r): string => $r->id, (new RelationshipsParticipant)->plan($pair)['moving']);

        return $this->onAbsorbed($pair)->count()
            + Citation::query()->where('claim_type', ClaimType::Relationship)->whereIn('claim_id', $moving)->count();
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
        $moved = [];
        foreach ($this->onAbsorbed($pair) as $citation) {
            $citation->change($citation->version, ['claim_id' => $pair->survivor->id], $pair->author);
            $moved[] = $citation->id;
        }

        return $moved;
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach ($stored as $id) {
            if (is_string($id)) {
                $citation = Citation::query()->findOrFail($id);
                $citation->change($citation->version, ['claim_id' => $pair->absorbed->id], $pair->author);
            }
        }
    }

    /** @return Collection<int, Citation> */
    private function onAbsorbed(MergePair $pair): Collection
    {
        return Citation::query()->on(ClaimType::Observation, $pair->absorbed->id)->orderBy('created_at')->orderBy('id')->get();
    }
}
