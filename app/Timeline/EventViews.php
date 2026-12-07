<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Categories\Categories;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\AttackPatternRefData;
use App\Data\EventData;
use App\Data\EventDetailData;
use App\Data\ObservationRefData;
use App\Data\SkewData;
use App\Data\TagData;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Records\Markings;
use App\Records\ReviewState;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\RefKind;
use App\Tags\TagColour;
use App\Tags\Tags;
use App\Text\Markdown;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/** Events and Clock Skews as the API shows them, with Clock Skew applied: a time is shifted by the accepted Skew of the lowest-coded linked Host that has one. */
final class EventViews
{
    public function __construct(private readonly ObservationPresenter $citations, private readonly Tags $tags, private readonly Categories $categories) {}

    /**
     * @param  list<Event>  $events
     * @return list<EventData>
     */
    public function summaries(Incident $incident, array $events): array
    {
        if ($events === []) {
            return [];
        }
        EloquentCollection::make($events)->load('author');
        $ids = array_map(static fn (Event $e): string => $e->id, $events);
        $links = [];
        $roles = [];
        foreach (EventLink::query()->with('observation')->whereIn('event_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $link) {
            $links[$link->event_id][] = $link->observation;
            $link->role === EventLinkRole::Involved || $roles[$link->event_id][$link->role->value][] = self::ref($link->observation);
        }
        $counts = Citation::query()->whereIn('claim_id', $ids)->where('claim_type', ClaimType::Event)
            ->selectRaw('claim_id, count(*) as n')->groupBy('claim_id')->pluck('n', 'claim_id');
        $patterns = [];
        $software = [];
        foreach (ReferenceLink::query()->with('reference')->where('source_type', LinkSource::Event)->whereIn('source_id', $ids)
            ->where('review_state', '!=', ReviewState::Rejected)->orderBy('code')->get() as $link) {
            if ($link->type !== LinkType::Uses) {
                continue;
            }
            $label = $link->reference->external_id ?? $link->reference->code;
            if ($link->reference->kind === RefKind::AttackPattern) {
                $patterns[$link->source_id][] = $label;
            } else {
                $software[$link->source_id][] = $label;
            }
        }
        $tags = $this->tags->forRecords($events);
        $categories = $this->categories->forRecords($events);
        $skews = $this->skewsByHost($incident, acceptedOnly: true);
        $skewViews = array_combine(array_keys($skews), $this->skews(array_values($skews)));

        $rows = [];
        foreach ($events as $event) {
            $linked = $links[$event->id] ?? [];
            $refs = array_map(self::ref(...), $linked);
            $skewed = array_values(array_filter($linked, static fn (Observation $o): bool => isset($skews[$o->id])));
            usort($skewed, static fn (Observation $a, Observation $b): int => strcmp($a->code, $b->code));
            $skew = $skewed === [] ? null : $skewViews[$skewed[0]->id];
            $shift = $skew === null ? 0 : $skew->offset_seconds;
            $cited = $counts[$event->id] ?? 0;
            assert(is_numeric($cited));

            $rows[] = new EventData(
                $event->code,
                $event->kind,
                $event->actor_side,
                $event->basis,
                $event->confidence,
                $event->title,
                $event->description,
                Markdown::toHtml($event->description),
                $event->starts_at->addSeconds($shift)->toIso8601ZuluString(),
                $event->ends_at?->addSeconds($shift)->toIso8601ZuluString(),
                $event->starts_at->toIso8601ZuluString(),
                $event->precision,
                $event->original_timestamp,
                $event->source_zone,
                $skew,
                array_map(static fn (Observation $o): string => $o->code, array_slice($skewed, 1)),
                array_values(array_filter($refs, static fn (ObservationRefData $r): bool => $r->kind === Kind::Host)),
                array_values(array_filter($refs, static fn (ObservationRefData $r): bool => $r->kind === Kind::UserAccount)),
                $refs,
                $roles[$event->id][EventLinkRole::Source->value] ?? [],
                $roles[$event->id][EventLinkRole::Target->value] ?? [],
                array_values(array_map(static fn (Observation $o): string => $o->code, array_filter($linked, static fn (Observation $o): bool => $o->kind === Kind::ThreatActor))),
                $patterns[$event->id] ?? [],
                $software[$event->id] ?? [],
                $event->author->username,
                $event->author->kind,
                $event->created_at->toIso8601ZuluString(),
                (int) $cited,
                (int) $cited === 0 && ! $event->isStatusChange(),
                $event->review_state,
                $event->version,
                Markings::tlp($event, $incident),
                Markings::pap($event, $incident),
                $event->tlp === null,
                $event->pap === null,
                $tags[$event->id] ?? [],
                $categories[$event->id]['name'] ?? null,
                $categories[$event->id]['retired'] ?? false,
                self::highlight($tags[$event->id] ?? []),
            );
        }

        return $rows;
    }

    public function summary(Incident $incident, Event $event): EventData
    {
        return $this->summaries($incident, [$event])[0];
    }

    public function detail(Incident $incident, Event $event, Principal $viewer): EventDetailData
    {
        $citedBy = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::Event)->where('target_id', $event->id)->get()
            ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->all();
        $citedBy = array_values($citedBy);

        return EventDetailData::fromEvent(
            $this->summary($incident, $event),
            $this->citations->citations(ClaimType::Event, [$event->id], $viewer)[$event->id] ?? [],
            $citedBy,
            $this->attackPatternNames($event),
        );
    }

    /** @return list<AttackPatternRefData> */
    private function attackPatternNames(Event $event): array
    {
        $names = [];
        foreach (ReferenceLink::query()->with('reference')->where('source_type', LinkSource::Event)->where('source_id', $event->id)
            ->where('review_state', '!=', ReviewState::Rejected)->orderBy('code')->get() as $link) {
            if ($link->type === LinkType::Uses && $link->reference->kind === RefKind::AttackPattern) {
                $names[] = new AttackPatternRefData($link->reference->external_id ?? $link->reference->code, $link->reference->name);
            }
        }

        return $names;
    }

    public function skew(ClockSkew $skew): SkewData
    {
        return $this->skews([$skew])[0];
    }

    /** @return list<SkewData> by Host code */
    public function skewsOf(Incident $incident): array
    {
        $rows = $this->skews(array_values($this->skewsByHost($incident, acceptedOnly: false)));
        usort($rows, static fn (SkewData $a, SkewData $b): int => strcmp($a->host->code, $b->host->code));

        return $rows;
    }

    /** @return array<string, ClockSkew> Host id to its live Clock Skew */
    private function skewsByHost(Incident $incident, bool $acceptedOnly): array
    {
        $skews = ClockSkew::query()->where('incident_id', $incident->id)
            ->when($acceptedOnly, static fn ($q) => $q->where('review_state', ReviewState::Accepted))->get();

        $byHost = [];
        foreach ($skews as $skew) {
            $byHost[$skew->host_id] = $skew;
        }

        return $byHost;
    }

    /**
     * @param  list<ClockSkew>  $skews
     * @return list<SkewData>
     */
    private function skews(array $skews): array
    {
        $ids = array_map(static fn (ClockSkew $s): string => $s->id, $skews);
        $evidence = [];
        foreach (DB::table('citations')->join('evidence', 'evidence.id', '=', 'citations.evidence_id')
            ->where('citations.claim_type', ClaimType::ClockSkew->value)->whereIn('citations.claim_id', $ids)->whereNull('citations.deleted_at')
            ->orderBy('citations.created_at')->orderBy('citations.id')->get(['citations.claim_id', 'evidence.code']) as $row) {
            if (is_string($row->claim_id) && is_string($row->code)) {
                $evidence[$row->claim_id][] = $row->code;
            }
        }
        EloquentCollection::make($skews)->load(['host', 'author']);
        $marks = Markings::of($skews);
        $tags = $this->tags->forRecords($skews);

        return array_map(fn (ClockSkew $s): SkewData => new SkewData(
            $s->code,
            $s->review_state,
            self::ref($s->host),
            $s->offset_seconds,
            $s->label(),
            $s->note,
            $evidence[$s->id] ?? [],
            $s->author->username,
            $s->created_at->toIso8601ZuluString(),
            $s->version,
            $marks[$s->id]->tlp,
            $marks[$s->id]->pap,
            $marks[$s->id]->tlpInherited,
            $marks[$s->id]->papInherited,
            $tags[$s->id] ?? [],
        ), $skews);
    }

    /** @param list<TagData> $tags in Tag order */
    private static function highlight(array $tags): ?TagColour
    {
        foreach ($tags as $tag) {
            if ($tag->color !== null) {
                return $tag->color;
            }
        }

        return null;
    }

    private static function ref(Observation $o): ObservationRefData
    {
        return new ObservationRefData($o->code, $o->kind, $o->name);
    }
}
