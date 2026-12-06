<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Categories\Categories;
use App\Categories\CategorySubject;
use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\Codes;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinks;
use App\ReferenceData\RefKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording Events, linking them to Observations and citing Evidence for them. */
final class Events
{
    public function __construct(private readonly Citations $citations, private readonly ReferenceLinks $links, private readonly ReferenceItems $items, private readonly Categories $categories) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Event
    {
        return Event::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Event not found');
    }

    /**
     * @throws ValidationException
     */
    public function record(Incident $incident, NewEvent $new, Principal $author): Event
    {
        $this->checkRange($new->time, $new->endTime);

        return DB::transaction(function () use ($incident, $new, $author): Event {
            $event = Event::query()->create([
                'category_id' => $this->categories->resolve(CategorySubject::Event, null, $new->category, null),
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'EVT', 'events'),
                'kind' => $new->kind,
                'title' => EventTitle::resolve($new->title, $new->description),
                'description' => $new->description,
                'starts_at' => $new->time,
                'ends_at' => $new->endTime,
                'precision' => $new->precision,
                'original_timestamp' => $new->originalTimestamp,
                'source_zone' => $new->sourceZone,
                'review_state' => ReviewState::initialFor($author),
                'author_id' => $author->id,
            ]);
            $this->syncLinks($incident, $event, $new->observations, $new->threatActors, $author);
            $this->syncUses($incident, $event, $new->attackPatterns, [RefKind::AttackPattern], 'attack_patterns', $author);
            $this->syncUses($incident, $event, $new->software, [RefKind::Malware, RefKind::Tool], 'software', $author);
            foreach ($new->citations as $i => $citation) {
                $this->citations->add($incident, ClaimType::Event, $event->id, $citation, $author, "citations.{$i}.evidence");
            }

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $columns  Event columns being changed; `category` is a name (null clears)
     * @param  list<string>|null  $observations  replaces the plain Observation links when given
     * @param  list<string>|null  $threatActors  replaces the Threat Actor links when given
     * @param  list<string>|null  $attackPatterns  replaces the Attack Pattern links when given
     * @param  list<string>|null  $software  replaces the Malware and Tool links when given
     *
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function edit(Event $event, int $version, array $columns, ?array $observations, ?array $threatActors, ?array $attackPatterns, ?array $software, Principal $author): Event
    {
        self::refuseStatusChange($event);
        $incident = Incident::query()->findOrFail($event->incident_id);

        return DB::transaction(function () use ($incident, $event, $version, $columns, $observations, $threatActors, $attackPatterns, $software, $author): Event {
            $stored = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            $start = $columns['starts_at'] ?? $stored->starts_at;
            $end = array_key_exists('ends_at', $columns) ? $columns['ends_at'] : $stored->ends_at;
            assert($start instanceof CarbonImmutable && ($end === null || $end instanceof CarbonImmutable));
            $this->checkRange($start, $end);

            $changed = false;
            if ($observations !== null || $threatActors !== null) {
                $changed = $this->syncLinks($incident, $stored, $observations, $threatActors, $author);
            }
            if ($attackPatterns !== null) {
                $changed = $this->syncUses($incident, $stored, $attackPatterns, [RefKind::AttackPattern], 'attack_patterns', $author) || $changed;
            }
            if ($software !== null) {
                $changed = $this->syncUses($incident, $stored, $software, [RefKind::Malware, RefKind::Tool], 'software', $author) || $changed;
            }
            if ($changed) {
                $columns['link_revision'] = $stored->link_revision + 1;
            }
            if (array_key_exists('category', $columns)) {
                $name = $columns['category'];
                unset($columns['category']);
                $columns['category_id'] = $this->categories->resolve(CategorySubject::Event, null, is_string($name) ? $name : null, $stored->category_id);
            }

            return $stored->change($version, $columns, $author);
        });
    }

    /**
     * Removes the Event with its links and Citations; they stay in the audit log. Refused while a Finding cites it.
     *
     * @throws StaleRecord
     * @throws ConflictHttpException
     */
    public function delete(Event $event, int $version, Principal $author): void
    {
        self::refuseStatusChange($event);
        DB::transaction(function () use ($event, $version, $author): void {
            $event->tombstone($version, $author);

            $citing = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::Event)->where('target_id', $event->id)->get()
                ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->values()->all();
            if ($citing !== []) {
                throw new CodedConflict('Cited by '.implode(', ', $citing).'; remove those Citations first.', array_values($citing));
            }

            ReferenceLink::query()->where('source_type', LinkSource::Event)->where('source_id', $event->id)->get()
                ->each(fn (ReferenceLink $l) => $this->links->withdraw($l, $l->version, $author));
            $owned = [
                ...EventLink::query()->where('event_id', $event->id)->get()->all(),
                ...Citation::query()->on(ClaimType::Event, $event->id)->get()->all(),
            ];
            array_map(static fn (Record $r): Record => $r->tombstone($r->version, $author), $owned);
        });
    }

    /**
     * @throws ValidationException
     */
    public function cite(Incident $incident, Event $event, NewCitation $cite, Principal $author): Citation
    {
        self::refuseStatusChange($event);

        return $this->citations->add($incident, ClaimType::Event, $event->id, $cite, $author);
    }

    /** @throws ConflictHttpException */
    public static function refuseStatusChange(Event $event): void
    {
        if ($event->isStatusChange()) {
            throw new ConflictHttpException("{$event->code} records an Incident Status change and cannot be changed.");
        }
    }

    /**
     * @param  list<string>|null  $observations
     * @param  list<string>|null  $threatActors
     *
     * @throws ValidationException
     */
    private function syncLinks(Incident $incident, Event $event, ?array $observations, ?array $threatActors, Principal $author): bool
    {
        $live = EventLink::query()->with('observation')->where('event_id', $event->id)->get();
        $keep = static fn (bool $actors): array => $live->filter(static fn (EventLink $l): bool => ($l->observation->kind === Kind::ThreatActor) === $actors)
            ->map(static fn (EventLink $l): string => $l->observation_id)->values()->all();

        $plain = $observations === null ? $keep(false) : $this->resolve($incident, $observations, 'observations');
        $actors = $threatActors === null ? $keep(true) : $this->resolve($incident, $threatActors, 'threat_actors', Kind::ThreatActor);
        $wanted = array_values(array_unique([...$plain, ...$actors]));

        foreach ($live as $link) {
            if (! in_array($link->observation_id, $wanted, true)) {
                $link->tombstone($link->version, $author);
            }
        }
        $have = $live->map(static fn (EventLink $l): string => $l->observation_id)->all();
        $added = array_diff($wanted, $have);
        foreach ($added as $id) {
            EventLink::query()->create(['incident_id' => $incident->id, 'event_id' => $event->id, 'observation_id' => $id, 'author_id' => $author->id]);
        }

        return $added !== [] || array_diff($have, $wanted) !== [];
    }

    /**
     * @param  list<string>  $refs  Reference Data codes or external ids
     * @param  list<RefKind>  $kinds
     *
     * @throws ValidationException
     */
    private function syncUses(Incident $incident, Event $event, array $refs, array $kinds, string $field, Principal $author): bool
    {
        $wanted = [];
        foreach ($refs as $i => $ref) {
            try {
                $item = $this->items->find($ref);
            } catch (NotFoundHttpException) {
                throw ValidationException::withMessages(["{$field}.{$i}" => ["{$ref} is not in Reference Data."]]);
            }
            if (! in_array($item->kind, $kinds, true)) {
                throw ValidationException::withMessages(["{$field}.{$i}" => ["{$ref} is not ".implode(' or ', array_map(static fn (RefKind $k): string => $k->label(), $kinds)).'.']]);
            }
            $wanted[$item->id] = $item;
        }

        $live = ReferenceLink::query()->with('reference')->where('source_type', LinkSource::Event)->where('source_id', $event->id)
            ->get()->filter(static fn (ReferenceLink $l): bool => in_array($l->reference->kind, $kinds, true));
        $dropped = $live->filter(static fn (ReferenceLink $l): bool => ! isset($wanted[$l->reference_id]));
        foreach ($dropped as $link) {
            $this->links->withdraw($link, $link->version, $author);
        }
        $have = $live->pluck('reference_id')->all();
        $added = array_filter($wanted, static fn (ReferenceItem $i): bool => ! in_array($i->id, $have, true));
        foreach ($added as $item) {
            $this->links->record($incident, LinkType::Uses, $event->code, $item->code, null, '', [], $author);
        }

        return $dropped->isNotEmpty() || $added !== [];
    }

    /**
     * @param  list<string>  $codes
     * @return list<string> Observation ids
     *
     * @throws ValidationException
     */
    private function resolve(Incident $incident, array $codes, string $field, ?Kind $only = null): array
    {
        $found = Observation::query()->live()->where('incident_id', $incident->id)->whereIn('code', $codes)->get()->keyBy('code');
        $ids = [];
        foreach ($codes as $i => $code) {
            $observation = $found->get($code) ?? throw ValidationException::withMessages(["{$field}.{$i}" => ["{$code} is not an Observation in this Incident."]]);
            if ($only !== null && $observation->kind !== $only) {
                throw ValidationException::withMessages(["{$field}.{$i}" => ["{$code} is not a Threat Actor."]]);
            }
            $ids[] = $observation->id;
        }

        return $ids;
    }

    /** @throws ValidationException */
    private function checkRange(CarbonImmutable $start, ?CarbonImmutable $end): void
    {
        if ($end !== null && $end->lt($start)) {
            throw ValidationException::withMessages(['end_time' => ['end_time must not be before time.']]);
        }
    }
}
