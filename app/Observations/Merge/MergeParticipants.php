<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;

/** The record types that follow an Observation through a Merge, listed once here. */
final class MergeParticipants
{
    /** @return list<MergeParticipant> in the order they move */
    public static function all(): array
    {
        $participants = [
            new RelationshipsParticipant,
            new HostedParticipant,
            new ReferencesParticipant,
            new ExposuresParticipant,
            new VerdictsParticipant,
            new ReferenceLinksParticipant,
            new CitationsParticipant,
            new EventLinksParticipant,
            new ClockSkewParticipant,
            new CourseOfActionTargetsParticipant,
            new IndicatorLinksParticipant,
            new TagsParticipant,
        ];
        usort($participants, static fn (MergeParticipant $a, MergeParticipant $b): int => $a->order() <=> $b->order());

        return $participants;
    }

    /** @return list<MergeParticipant> */
    public static function applicable(Kind $kind): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (MergeParticipant $p): bool => $p->kinds() === null || in_array($kind, $p->kinds(), true),
        ));
    }
}
