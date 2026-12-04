<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\FindingLink;
use App\Findings\LinkTarget;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Codes;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording Events, linking them to Observations and citing Evidence for them. */
final class Events
{
    public function __construct(private readonly Citations $citations) {}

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
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'EVT', 'events'),
                'kind' => $new->kind,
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
            foreach ($new->citations as $i => $citation) {
                $this->citations->add($incident, ClaimType::Event, $event->id, $citation, $author, "citations.{$i}.evidence");
            }

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $columns  Event columns being changed
     * @param  list<string>|null  $observations  replaces the plain Observation links when given
     * @param  list<string>|null  $threatActors  replaces the Threat Actor links when given
     *
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function edit(Event $event, int $version, array $columns, ?array $observations, ?array $threatActors, Principal $author): Event
    {
        $incident = Incident::query()->findOrFail($event->incident_id);

        return DB::transaction(function () use ($incident, $event, $version, $columns, $observations, $threatActors, $author): Event {
            $stored = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            $start = $columns['starts_at'] ?? $stored->starts_at;
            $end = array_key_exists('ends_at', $columns) ? $columns['ends_at'] : $stored->ends_at;
            assert($start instanceof CarbonImmutable && ($end === null || $end instanceof CarbonImmutable));
            $this->checkRange($start, $end);

            if ($observations !== null || $threatActors !== null) {
                $columns['link_revision'] = $stored->link_revision + ($this->syncLinks($incident, $stored, $observations, $threatActors, $author) ? 1 : 0);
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
        DB::transaction(function () use ($event, $version, $author): void {
            $event->tombstone($version, $author);

            $citing = FindingLink::query()->with('finding')->where('target_type', LinkTarget::Event)->where('target_id', $event->id)->get()
                ->map(static fn (FindingLink $l): string => $l->finding->code)->unique()->sort()->values()->all();
            if ($citing !== []) {
                throw new ConflictHttpException('Cited by '.implode(', ', $citing).'; remove those Citations first.');
            }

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
        return $this->citations->add($incident, ClaimType::Event, $event->id, $cite, $author);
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
