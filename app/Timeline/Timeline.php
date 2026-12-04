<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\TimelineColumnData;
use App\Data\TimelineData;
use App\Incidents\Incident;
use App\Observations\Kind;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;

/** Events in Clock Skew-applied time order, filtered. Computed on every read; nothing about it is stored. */
final class Timeline
{
    public function __construct(private readonly EventViews $views) {}

    /** @param list<string> $columns */
    public function build(Incident $incident, TimelineFilter $filter, array $columns, bool $dropProposed = false): TimelineData
    {
        ['total' => $total, 'events' => $events] = $this->matching($incident, $filter, $dropProposed);

        return new TimelineData(
            $total,
            count($events),
            count(array_filter($events, static fn (EventData $e): bool => $e->uncited)),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key] ?? $key), $columns),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key]), Columns::keys()),
            $events,
        );
    }

    /** @return array{total: int, events: list<EventData>} `total` counts the Incident's Events before filtering */
    public function matching(Incident $incident, TimelineFilter $filter, bool $dropProposed = false): array
    {
        $views = $this->views->summaries($incident, array_values(Event::query()->where('incident_id', $incident->id)->orderBy('position')->get()->all()));
        $matched = array_values(array_filter($views, fn (EventData $e): bool => self::matches($e, $filter) && ! ($dropProposed && $e->review_state === ReviewState::Proposed)));
        usort($matched, static fn (EventData $a, EventData $b): int => [$a->time, $a->code] <=> [$b->time, $b->code]);

        return ['total' => count($views), 'events' => $matched];
    }

    private static function matches(EventData $e, TimelineFilter $f): bool
    {
        $contains = static fn (string $haystack, string $needle): bool => str_contains(mb_strtolower($haystack), mb_strtolower($needle));

        return ($f->reviewStates === [] || in_array($e->review_state, $f->reviewStates, true))
            && ($f->hosts === [] || array_intersect(self::codes($e->hosts), $f->hosts) !== [])
            && ($f->userAccounts === [] || array_intersect(self::codes($e->user_accounts), $f->userAccounts) !== [])
            && ($f->observations === [] || array_intersect(self::codes($e->observations), $f->observations) !== [])
            && ($f->from === null || CarbonImmutable::parse($e->end_time ?? $e->time)->gte($f->from))
            && ($f->to === null || CarbonImmutable::parse($e->time)->lte($f->to))
            && ($f->kind === null || $e->kind === $f->kind)
            && ($f->text === '' || $contains("{$e->code} {$e->description}", $f->text))
            && ($f->threatActor === '' || array_any($e->observations, static fn (ObservationRefData $r): bool => $r->kind === Kind::ThreatActor && $contains("{$r->code} {$r->name}", $f->threatActor)))
            && ($f->attackPattern === '' || array_any($e->attack_patterns, static fn (string $t): bool => $contains($t, $f->attackPattern)))
            && ($f->author === '' || $e->author === $f->author)
            && match ($f->citations) {
                CitationFilter::All => true,
                CitationFilter::Cites => $e->citation_count > 0,
                CitationFilter::Without => $e->uncited,
            };
    }

    /**
     * @param  list<ObservationRefData>  $refs
     * @return list<string>
     */
    private static function codes(array $refs): array
    {
        return array_map(static fn (ObservationRefData $r): string => $r->code, $refs);
    }
}
