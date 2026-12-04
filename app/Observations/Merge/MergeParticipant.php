<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Models\Principal;
use App\Observations\Kind;

/**
 * A record type that follows an Observation through a Merge. `move` returns a JSON-able snapshot of exactly what it
 * changed, stored on the Merge, and `restore` undoes it from that snapshot. Register participants in `MergeParticipants`.
 */
interface MergeParticipant
{
    /** Key of the snapshot in the Merge record; unique across participants. */
    public function name(): string;

    /** What the preview calls the moved records, for example `Relationships`. */
    public function label(): string;

    /**
     * Kinds of absorbed Observation this applies to; null means every kind.
     *
     * @return list<Kind>|null
     */
    public function kinds(): ?array;

    /** Moves run in ascending order and are restored in descending order. */
    public function order(): int;

    public function count(MergePair $pair): int;

    /** @return list<array{absorbed: string, survivor: string}> records that already exist on the survivor and merge into it */
    public function collisions(MergePair $pair): array;

    /** @return list<array{code: string, author: Principal}> moving claims still awaiting review */
    public function proposed(MergePair $pair): array;

    /** @return array<mixed> */
    public function move(MergePair $pair): array;

    /** @param array<mixed> $stored */
    public function restore(MergePair $pair, array $stored): void;
}
