<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\TimelineCountData;
use BackedEnum;

/** How many of the given Events each filter option holds. */
final class OptionCounts
{
    /**
     * @param  list<BackedEnum>  $cases
     * @param  list<EventData>  $events
     * @param  callable(EventData): string  $valueOf
     * @return list<TimelineCountData> every case, including those no Event has
     */
    public static function enums(array $cases, array $events, callable $valueOf): array
    {
        $counts = array_count_values(array_map($valueOf, $events));

        return array_map(static fn (BackedEnum $c): TimelineCountData => new TimelineCountData((string) $c->value, (string) $c->value, $counts[$c->value] ?? 0), $cases);
    }

    /**
     * @param  list<EventData>  $events
     * @return list<TimelineCountData> every Basis, then `none`
     */
    public static function basis(array $events): array
    {
        return [
            ...self::enums(EventBasis::cases(), $events, static fn (EventData $e): string => $e->basis->value ?? ''),
            new TimelineCountData('none', 'none', count(array_filter($events, static fn (EventData $e): bool => $e->basis === null))),
        ];
    }

    /**
     * @param  list<EventData>  $events
     * @return list<TimelineCountData>
     */
    public static function citations(array $events): array
    {
        return [
            new TimelineCountData(CitationFilter::Cites->value, 'Cited', count(array_filter($events, static fn (EventData $e): bool => $e->citation_count > 0))),
            new TimelineCountData(CitationFilter::Without->value, 'Uncited', count(array_filter($events, static fn (EventData $e): bool => $e->uncited))),
        ];
    }

    /**
     * @param  list<EventData>  $events
     * @param  callable(EventData): list<ObservationRefData>  $refsOf
     * @return list<TimelineCountData> Observations on at least one Event, most Events first
     */
    public static function refs(array $events, callable $refsOf): array
    {
        $names = [];
        $counts = [];
        foreach ($events as $e) {
            foreach (array_unique(array_map(static fn (ObservationRefData $r): string => $r->code, $refsOf($e))) as $code) {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
            foreach ($refsOf($e) as $ref) {
                $names[$ref->code] = $ref->name;
            }
        }
        arsort($counts);

        return array_map(static fn (string $code, int $n): TimelineCountData => new TimelineCountData($code, $names[$code], $n), array_map('strval', array_keys($counts)), array_values($counts));
    }
}
