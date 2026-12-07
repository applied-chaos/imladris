<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Records\Record;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\Timeline\Event;
use App\Timeline\EventLink;
use App\Timeline\Events;
use App\Timeline\EventTitle;
use App\Timeline\NewEvent;
use App\Timeline\Precision;
use Illuminate\Database\Eloquent\Builder;

final class EventHandler extends RecordHandler
{
    public function __construct(private readonly Events $events) {}

    public function type(): RecordType
    {
        return RecordType::Event;
    }

    public function model(): string
    {
        return Event::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Event;
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $end = $record->optionalString('end_time');
        $new = NewEvent::fromInput([
            'title' => $record->string('title'),
            'description' => $record->string('description'),
            'time' => $record->string('time'),
            'end_time' => $end,
            'kind' => $record->string('kind', 'other'),
            'precision' => $record->string('precision', Precision::Second->value),
            'original_timestamp' => $record->string('original_timestamp'),
            'source_zone' => $record->string('source_zone', 'UTC'),
            'observations' => array_map(static fn (string $o): string => $ctx->ref($o, RecordType::Observation), $record->strings('observations')),
            'threat_actors' => array_map(static fn (string $o): string => $ctx->ref($o, RecordType::Observation), $record->strings('threat_actors')),
            'sources' => array_map(static fn (string $o): string => $ctx->ref($o, RecordType::Observation), $record->strings('sources')),
            'targets' => array_map(static fn (string $o): string => $ctx->ref($o, RecordType::Observation), $record->strings('targets')),
            'actor_side' => $record->optionalString('actor_side'),
            'basis' => $record->optionalString('basis'),
            'confidence' => $record->optionalInt('confidence'),
            'attack_patterns' => $record->strings('attack_patterns'),
            'software' => $record->strings('software'),
            'citations' => $record->maps('citations'),
            'category' => $record->optionalString('category'),
        ]);

        $existing = $this->naturalKeyQuery($new, $ctx)->first();
        if ($existing !== null) {
            return $this->matched($existing, $existing->code, $record, $ctx);
        }

        $created = $this->events->record($ctx->incident, $new, $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Event);

        return new Applied($settled, $settled->code, Outcome::Created, $new->precision === Precision::Second ? [] : ["{$new->precision->value} precision"]);
    }

    public function describe(array $ids): array
    {
        return $this->column(Event::withTrashed()->whereIn('id', $ids)->pluck('title', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        $links = ReferenceLink::withTrashed()->where('source_type', LinkSource::Event)->where('source_id', $record->id)->get();

        return [
            ...Citation::withTrashed()->on(ClaimType::Event, $record->id)->get()->all(),
            ...EventLink::withTrashed()->where('event_id', $record->id)->get()->all(),
            ...$links->all(),
            ...($links->isEmpty() ? [] : Citation::withTrashed()->where('claim_type', ClaimType::ReferenceLink)->whereIn('claim_id', $links->pluck('id'))->get()->all()),
        ];
    }

    public function needs(Record $record): array
    {
        return array_values(EventLink::withTrashed()->where('event_id', $record->id)->get()->map(static fn (EventLink $l): string => $l->observation_id)->all());
    }

    /** @return Builder<Event> */
    private function naturalKeyQuery(NewEvent $new, ApplyContext $ctx): Builder
    {
        return Event::query()->where('incident_id', $ctx->incident->id)->where('description', $new->description)
            ->when($new->description === '', static fn ($q) => $q->where('title', EventTitle::resolve($new->title, '')))
            ->where('starts_at', $new->time)->where('kind', $new->kind)->where('precision', $new->precision)
            ->when($new->endTime === null, static fn ($q) => $q->whereNull('ends_at'), static fn ($q) => $q->where('ends_at', $new->endTime));
    }
}
