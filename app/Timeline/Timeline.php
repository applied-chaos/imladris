<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionPurpose;
use App\Actions\ActionRevision;
use App\Actions\ActionVisibility;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionType;
use App\Assertions\SubjectKind;
use App\Data\ActionData;
use App\Data\AssertionData;
use App\Data\ObservationData;
use App\Data\TimelineEntityData;
use App\Data\TimelineEvidenceData;
use App\Data\TimelineItemData;
use App\Data\TimelinePage;
use App\Data\TimelineTimeData;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Http\Api\ApiException;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Observations\ClockSkew\ClockSkewCorrection;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use App\Reviews\ReviewStates;
use App\Reviews\SupportChain;
use App\Support\Scalar;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The one place that unions an Incident's Observations, Assertions and Actions (ADR 0046, 0041, 0043). */
final class Timeline
{
    /** Rows of one kind read at a time while an Incident's items are built. */
    private const int CHUNK = 500;

    public const int UNKNOWN_CAP = 200;

    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    /**
     * One page of the timeline. `$cursor` is the `next_cursor` of the previous page; `$limit` counts placed items.
     *
     * Each kind is read in order of its stored instant a chunk at a time. A Clock-skew Correction moves an item by at most the
     * Incident's largest offset, so an item is final once every kind has been read to its effective instant plus that offset;
     * only the page and the skew window are ever held.
     */
    public function page(Incident $incident, TimelineFilter $filter, ?string $cursor, int $limit): TimelinePage
    {
        $after = $cursor === null ? null : self::decode($cursor);
        $sources = $this->sources($incident, $filter);

        $slice = $this->placed($sources, $filter, $after, $limit + 1);
        $more = count($slice) > $limit;
        $slice = array_slice($slice, 0, $limit);

        $unknown = $cursor === null ? $this->unknown($sources, $filter) : [];

        return new TimelinePage(
            $slice,
            array_slice($unknown, 0, self::UNKNOWN_CAP),
            count($unknown) > self::UNKNOWN_CAP,
            $more && $slice !== [] ? self::encode(self::key($slice[array_key_last($slice)])) : null,
        );
    }

    /**
     * The kinds the filter admits, each as rows in stored-instant order. At `as_of` an Assertion or Action may have had another
     * interval, which the stored columns do not show, so those are read whole and sorted instead.
     *
     * @return list<TimelineSource|list<TimelineItemData>>
     */
    private function sources(Incident $incident, TimelineFilter $filter): array
    {
        $entity = $filter->entity === null ? null : app(Entities::class)->canonical($filter->entity);
        $assertionOnly = $filter->confidence !== null || $filter->reviewStatus !== null;
        $slack = ClockSkewCorrection::query()->where('incident_id', $incident->id)->max(DB::raw('abs(offset_seconds)'));

        $sources = [];
        foreach ([ItemKind::Observation, ItemKind::Assertion, ItemKind::Action] as $kind) {
            if (($filter->kind !== null && $filter->kind !== $kind) || ($assertionOnly && $kind !== ItemKind::Assertion)) {
                continue;
            }
            $source = match ($kind) {
                ItemKind::Observation => $this->observations($incident, $entity, $filter, is_numeric($slack) ? (int) $slack : 0),
                ItemKind::Assertion => $this->assertions($incident, $entity, $filter),
                ItemKind::Action => $this->actions($incident, $entity, $filter),
            };
            $sources[] = $filter->asOf !== null && $kind !== ItemKind::Observation ? $this->materialise($source) : $source;
        }

        return $sources;
    }

    /**
     * @param  list<TimelineSource|list<TimelineItemData>>  $sources
     * @param  array{int, int, int}|null  $after
     * @return list<TimelineItemData> at most `$count` items after the cursor, in order, that pass the filter
     */
    private function placed(array $sources, TimelineFilter $filter, ?array $after, int $count): array
    {
        $streams = [];
        foreach ($sources as $source) {
            $slack = $source instanceof TimelineSource ? $source->slackSeconds * 1_000_000 : 0;
            $streams[] = new TimelineStream(
                $source instanceof TimelineSource ? $this->stream($source, $filter, $after === null ? null : $after[0] - $slack) : $this->replay($source, $filter),
                $slack,
            );
        }

        $buffer = [];
        $out = [];
        while (true) {
            $threshold = PHP_INT_MAX;
            $next = null;
            foreach ($streams as $index => $stream) {
                if (! $stream->rows->valid()) {
                    continue;
                }
                $bound = $stream->bound();
                if ($bound < $threshold) {
                    $threshold = $bound;
                    $next = $index;
                }
            }

            usort($buffer, static fn (TimelineItemData $a, TimelineItemData $b): int => self::key($a) <=> self::key($b));
            while ($buffer !== [] && ($next === null || self::key($buffer[0])[0] < $threshold)) {
                $out[] = array_shift($buffer);
                if (count($out) === $count) {
                    return $out;
                }
            }
            if ($next === null) {
                return $out;
            }

            [$raw, $item] = $streams[$next]->rows->current();
            $streams[$next]->rows->next();
            $streams[$next]->last = $raw;
            if ($item !== null && ($after === null || self::key($item) > $after)) {
                $buffer[] = $item;
            }
        }
    }

    /**
     * The kind's rows from `$fromMicros` (a stored instant, null for the start) on, a chunk at a time by keyset.
     *
     * @return Generator<int, array{int, TimelineItemData|null}> each row's stored instant in microseconds, and its item if it passes
     */
    private function stream(TimelineSource $source, TimelineFilter $filter, ?int $fromMicros): Generator
    {
        $chunk = max(1, config()->integer('timeline.chunk'));
        $base = ($source->query)(true)->selectRaw("({$source->raw}) as raw_instant")->whereRaw("{$source->raw} is not null");
        $fromMicros === null || $base->whereRaw("{$source->raw} >= ?", [self::timestamp($fromMicros)]);

        $last = null;
        while (true) {
            $query = (clone $base)->reorder()->orderByRaw($source->raw)->orderByRaw($source->number)->limit($chunk);
            $last === null || $query->whereRaw("({$source->raw}, {$source->number}) > (?, ?)", $last);
            $rows = $query->get();
            $items = [];
            foreach (($source->build)($rows) as $item) {
                $items[$item->id] = $item;
            }
            foreach ($rows as $row) {
                $item = $items[Scalar::string($row->getAttribute('id'))] ?? null;
                $instant = CarbonImmutable::parse(Scalar::string($row->getAttribute('raw_instant')))->utc();
                yield [$instant->getTimestamp() * 1_000_000 + $instant->micro, $item !== null && $this->matches($item, $filter) && $this->overlaps($item, $filter) ? $item : null];
                $last = [Scalar::string($row->getAttribute('raw_instant')), Scalar::int($row->getAttribute('reference_number'))];
            }
            if ($rows->count() < $chunk) {
                return;
            }
        }
    }

    /**
     * @param  list<TimelineItemData>  $items
     * @return Generator<int, array{int, TimelineItemData|null}>
     */
    private function replay(array $items, TimelineFilter $filter): Generator
    {
        $placed = array_values(array_filter($items, static fn (TimelineItemData $i): bool => self::instant($i) !== null));
        usort($placed, static fn (TimelineItemData $a, TimelineItemData $b): int => self::key($a) <=> self::key($b));
        foreach ($placed as $item) {
            yield [self::key($item)[0], $this->matches($item, $filter) && $this->overlaps($item, $filter) ? $item : null];
        }
    }

    /**
     * Items with no known time: all of them on the first page, at most `UNKNOWN_CAP` + 1 per kind, in order.
     *
     * @param  list<TimelineSource|list<TimelineItemData>>  $sources
     * @return list<TimelineItemData>
     */
    private function unknown(array $sources, TimelineFilter $filter): array
    {
        $found = [];
        foreach ($sources as $source) {
            if ($source instanceof TimelineSource) {
                $rows = ($source->query)(false)->whereRaw("{$source->raw} is null")->reorder()->orderByRaw($source->number)->limit(self::UNKNOWN_CAP + 1)->get();
                $items = ($source->build)($rows);
            } else {
                $items = array_values(array_filter($source, static fn (TimelineItemData $i): bool => self::instant($i) === null));
            }
            array_push($found, ...array_filter($items, fn (TimelineItemData $i): bool => $this->matches($i, $filter)));
        }
        usort($found, static fn (TimelineItemData $a, TimelineItemData $b): int => self::key($a) <=> self::key($b));

        return $found;
    }

    /**
     * @return list<TimelineItemData>
     */
    private function materialise(TimelineSource $source): array
    {
        $items = [];
        ($source->query)(false)->reorder()->orderByRaw($source->number)->chunk(self::CHUNK, function (Collection $rows) use ($source, &$items): void {
            array_push($items, ...($source->build)($rows));
        });

        return $items;
    }

    private static function timestamp(int $micros): string
    {
        return CarbonImmutable::createFromTimestampUTC(intdiv($micros, 1_000_000))->addMicroseconds($micros % 1_000_000)->format('Y-m-d H:i:s.uP');
    }

    private function matches(TimelineItemData $item, TimelineFilter $filter): bool
    {
        return ($filter->track === null || $item->track === $filter->track)
            && ($filter->type === null || $item->type === $filter->type)
            && ($filter->confidence === null || $item->confidence === $filter->confidence)
            && ($filter->reviewStatus === null || $item->review_status === $filter->reviewStatus);
    }

    private function overlaps(TimelineItemData $item, TimelineFilter $filter): bool
    {
        $start = self::parse($item->time->earliest ?? $item->time->latest);
        $end = self::parse($item->time->latest ?? $item->time->earliest);

        return ($filter->from === null || $end >= $filter->from) && ($filter->to === null || $start <= $filter->to);
    }

    private function observations(Incident $incident, ?Entity $entity, TimelineFilter $filter, int $slack): TimelineSource
    {
        $visibility = ObservationVisibility::of($this->viewer);
        $skew = new SkewLookup;

        return new TimelineSource(
            ItemKind::Observation,
            function (bool $windowed) use ($incident, $entity, $filter, $visibility, $slack): Builder {
                $query = ObservationListing::query($visibility, $incident, entity: $entity)->select('observations.*');
                $filter->asOf === null || $query->where('observations.imported_at', '<=', $filter->asOf);
                ObservationClasses::for($filter->track, $filter->type)?->narrow($query);
                if ($windowed) {
                    // The stored interval, widened by the largest Correction; `overlaps` judges the corrected time exactly.
                    $filter->from === null || $query->whereRaw('coalesce(observations.occurred_latest, observations.occurred_earliest) >= ?', [$filter->from->subSeconds($slack)]);
                    $filter->to === null || $query->whereRaw('coalesce(observations.occurred_earliest, observations.occurred_latest) <= ?', [$filter->to->addSeconds($slack)]);
                }

                return $query;
            },
            function (Collection $rows) use ($filter, $visibility, $skew): array {
                $items = [];
                foreach ($rows as $observation) {
                    assert($observation instanceof Observation);
                    $data = ObservationData::forViewing($observation, $visibility, false, $skew);
                    $class = $data->class_uid === null ? null : Vendor::class($data->class_uid);
                    $retracted = $data->retraction !== null && ($filter->asOf === null || self::parse($data->retraction->retracted_at) <= $filter->asOf);
                    $items[] = new TimelineItemData(
                        ItemKind::Observation,
                        $data->id,
                        $data->reference,
                        $data->incident_reference,
                        TrackMap::observation($class, $observation->track),
                        $class->name ?? 'other',
                        $data->class_name ?? 'Other',
                        $data->content_withheld ? null : ($data->summary ?? $data->class_name),
                        $data->content_withheld,
                        new TimelineTimeData($data->time->effective_earliest, $data->time->effective_latest, $data->time->earliest, $data->time->latest, $data->time->source_timestamp, $data->time->skew),
                        array_map(static fn ($e): TimelineEntityData => new TimelineEntityData($e->id, $e->reference, $e->name, $e->role), $data->entities),
                        array_map(static fn ($c): TimelineEvidenceData => new TimelineEvidenceData($data->reference, $c->evidence_item_id, $c->evidence_reference, $c->reference), $data->evidence),
                        null,
                        null,
                        null,
                        null,
                        $retracted,
                    );
                }

                return $items;
            },
            'coalesce(observations.occurred_earliest, observations.occurred_latest)',
            'observations.reference_number',
            $slack,
        );
    }

    private function assertions(Incident $incident, ?Entity $entity, TimelineFilter $filter): TimelineSource
    {
        $presenter = AssertionPresenter::for($this->viewer);
        /** @var list<string> $means */
        $means = $entity === null ? [] : array_values(Entity::query()->where('merged_into', $entity->id)->pluck('id')->push($entity->id)->all());
        $readable = Standing::of($this->viewer)->can(Capability::AssertionRead, $incident);

        return new TimelineSource(
            ItemKind::Assertion,
            function (bool $windowed) use ($incident, $filter, $readable): Builder {
                $query = Assertion::query()->select('assertions.*')->with('incident')->where('assertions.incident_id', $incident->id);
                $readable || $query->whereRaw('1 = 0');
                $filter->asOf === null || $query->where('assertions.created_at', '<=', $filter->asOf);
                $filter->reviewStatus === null || $query->whereIn('assertions.id', (new ReviewStates)->assertionIds($incident, null, $filter->reviewStatus, $filter->asOf));
                if ($filter->asOf === null) {
                    // The head row carries the current Revision's type and interval; an earlier Revision may differ, so `as_of` skips this.
                    $types = array_filter(AssertionType::cases(), static fn (AssertionType $t): bool => ($filter->track === null || TrackMap::assertion($t) === $filter->track) && ($filter->type === null || $t->value === $filter->type));
                    $query->whereIn('assertions.type', array_map(static fn (AssertionType $t): string => $t->value, $types));
                    $filter->confidence === null || $query->whereExists(static fn (QueryBuilder $latest) => $latest->selectRaw('1')->from('assessments')
                        ->whereColumn('assessments.assertion_revision_id', 'assertions.current_revision_id')
                        ->where('assessments.confidence', $filter->confidence->value)
                        ->whereRaw('assessments.recorded_at = (select max(newer.recorded_at) from assessments as newer where newer.assertion_revision_id = assessments.assertion_revision_id)'));
                    if ($windowed) {
                        $filter->from === null || $query->whereRaw('coalesce(assertions.occurred_latest, assertions.occurred_earliest) >= ?', [$filter->from]);
                        $filter->to === null || $query->whereRaw('coalesce(assertions.occurred_earliest, assertions.occurred_latest) <= ?', [$filter->to]);
                    }
                }

                return $query;
            },
            function (Collection $heads) use ($filter, $entity, $means, $presenter): array {
                $shown = $presenter->assertions($heads, $filter->asOf);
                if ($entity !== null) {
                    $instances = [];
                    foreach ($shown as $a) {
                        foreach ([$a->revision->subject, $a->revision->object] as $ref) {
                            $ref?->kind === SubjectKind::VulnerabilityInstance && $instances[] = $ref->id;
                        }
                    }
                    /** @var array<string, string> $onEntity */
                    $onEntity = DB::table('vulnerability_instances')->whereIn('id', $instances)->pluck('entity_id', 'id')->all();
                    $shown = array_values(array_filter($shown, static fn (AssertionData $a): bool => self::about($a, $means, $onEntity)));
                }
                $evidence = $this->assertionEvidence($shown);

                $items = [];
                foreach ($shown as $a) {
                    $revision = $a->revision;
                    $entities = [];
                    foreach ([['subject', $revision->subject], ['object', $revision->object]] as [$role, $ref]) {
                        $ref === null || $ref->kind !== SubjectKind::Entity || $entities[] = new TimelineEntityData($ref->id, $ref->reference, $ref->name, $role);
                    }

                    $items[] = new TimelineItemData(
                        ItemKind::Assertion,
                        $a->id,
                        $a->reference,
                        $a->incident_reference,
                        TrackMap::assertion($revision->type),
                        $revision->type->value,
                        Str::ucfirst(str_replace('_', ' ', $revision->type->value)),
                        $revision->statement,
                        false,
                        new TimelineTimeData($revision->occurred->earliest, $revision->occurred->latest, $revision->occurred->earliest, $revision->occurred->latest, null, null),
                        $entities,
                        $evidence[$a->id] ?? [],
                        $a->assessment?->confidence,
                        $a->disposition,
                        $a->review_status,
                        null,
                        false,
                    );
                }

                return $items;
            },
            'coalesce(assertions.occurred_earliest, assertions.occurred_latest)',
            'assertions.reference_number',
            0,
        );
    }

    private function actions(Incident $incident, ?Entity $entity, TimelineFilter $filter): TimelineSource
    {
        $presenter = ActionPresenter::for($this->viewer);
        $earliest = "(current_revision.payload->>'occurred_earliest')::timestamptz";

        return new TimelineSource(
            ItemKind::Action,
            function (bool $windowed) use ($incident, $entity, $filter): Builder {
                $query = ActionListing::query(ActionVisibility::of($this->viewer), $incident, $entity);
                $filter->asOf === null || $query->where('actions.created_at', '<=', $filter->asOf);
                if ($filter->asOf === null) {
                    if ($filter->track !== null || $filter->type !== null) {
                        // The current Revision's purpose; an earlier Revision may differ, so `as_of` skips this.
                        $purposes = array_filter(ActionPurpose::cases(), static fn (ActionPurpose $p): bool => ($filter->track === null || TrackMap::action($p) === $filter->track) && ($filter->type === null || $p->value === $filter->type));
                        $purposes === [] ? $query->whereRaw('1 = 0') : $query->whereRaw("current_revision.payload->>'purpose' in (".implode(',', array_fill(0, count($purposes), '?')).')', array_map(static fn (ActionPurpose $p): string => $p->value, $purposes));
                    }
                    if ($windowed) {
                        $filter->from === null || $query->whereRaw("coalesce((current_revision.payload->>'occurred_latest')::timestamptz, (current_revision.payload->>'occurred_earliest')::timestamptz) >= ?", [$filter->from]);
                        $filter->to === null || $query->whereRaw("coalesce((current_revision.payload->>'occurred_earliest')::timestamptz, (current_revision.payload->>'occurred_latest')::timestamptz) <= ?", [$filter->to]);
                    }
                }

                return $query;
            },
            function (Collection $rows) use ($filter, $presenter): array {
                $shown = [];
                foreach ($rows as $action) {
                    assert($action instanceof Action);
                    if ($filter->asOf === null) {
                        $shown[] = $presenter->current([$action])[0];

                        continue;
                    }
                    $revision = $action->revisionAsOf($filter->asOf);
                    $revision instanceof ActionRevision && $shown[] = $presenter->at($action, $revision->load('author'));
                }

                return array_map(static fn (ActionData $a): TimelineItemData => new TimelineItemData(
                    ItemKind::Action,
                    $a->id,
                    $a->reference,
                    $a->incident_reference,
                    TrackMap::action($a->purpose),
                    $a->purpose->value,
                    Str::ucfirst($a->purpose->value),
                    $a->summary,
                    false,
                    new TimelineTimeData($a->occurred_earliest, $a->occurred_latest, $a->occurred_earliest, $a->occurred_latest, $a->source_timestamp, null),
                    array_map(static fn ($t): TimelineEntityData => new TimelineEntityData($t->id, $t->reference, $t->name, null), $a->targets),
                    array_merge([], ...array_map(static fn (ObservationData $o): array => array_map(static fn ($c): TimelineEvidenceData => new TimelineEvidenceData($o->reference, $c->evidence_item_id, $c->evidence_reference, $c->reference), $o->evidence), $a->supporting)),
                    null,
                    null,
                    null,
                    $a->status,
                    false,
                ), $shown);
            },
            "coalesce({$earliest}, (current_revision.payload->>'occurred_latest')::timestamptz)",
            'actions.reference_number',
            0,
        );
    }

    /**
     * Whether the subject or object is one of `$means`, directly or as the Entity a Vulnerability Instance is on.
     *
     * @param  list<string>  $means
     * @param  array<string, string>  $onEntity  Entity id by Vulnerability Instance id
     */
    private static function about(AssertionData $a, array $means, array $onEntity): bool
    {
        foreach ([$a->revision->subject, $a->revision->object] as $ref) {
            $id = $ref === null ? null : ($ref->kind === SubjectKind::VulnerabilityInstance ? ($onEntity[$ref->id] ?? null) : $ref->id);
            if ($id !== null && in_array($id, $means, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The places in Evidence an Assertion rests on: the citations of every Observation that supports it, directly or through the
     * Assertions it names, among those the caller may read.
     *
     * @param  list<AssertionData>  $assertions
     * @return array<string, list<TimelineEvidenceData>> by Assertion id
     */
    private function assertionEvidence(array $assertions): array
    {
        $chains = SupportChain::walk(array_map(static fn (AssertionData $a): string => $a->revision->id, $assertions));
        $ids = [];
        foreach ($chains as $chain) {
            foreach ($chain->supportingObservationIds() as $id) {
                $ids[$id] = true;
            }
        }
        $observations = ObservationVisibility::of($this->viewer)->scope(Observation::query())->with(['citations.item'])->whereIn('observations.id', array_keys($ids))->get()->keyBy('id');

        $by = [];
        foreach ($assertions as $a) {
            $rows = [];
            foreach ($chains[$a->revision->id]->supportingObservationIds() as $id) {
                $observation = $observations->get($id);
                if ($observation === null) {
                    continue;
                }
                foreach ($observation->citations as $citation) {
                    $rows[] = new TimelineEvidenceData($observation->reference, $citation->evidence_item_id, $citation->item->reference, $citation->reference);
                }
            }
            $by[$a->id] = $rows;
        }

        return $by;
    }

    private static function parse(?string $time): ?CarbonImmutable
    {
        return $time === null ? null : CarbonImmutable::parse($time)->utc();
    }

    /** The instant an item is placed at: its earliest bound, else its latest; null when it has no known time. */
    private static function instant(TimelineItemData $item): ?CarbonImmutable
    {
        return self::parse($item->time->earliest ?? $item->time->latest);
    }

    /** @return array{int, int, int} microseconds, kind order, reference number */
    private static function key(TimelineItemData $item): array
    {
        $at = self::instant($item);
        $number = (int) Str::afterLast($item->reference, '-');

        return [$at === null ? 0 : $at->getTimestamp() * 1_000_000 + $at->micro, $item->kind->order(), $number];
    }

    /** @param array{int, int, int} $key */
    private static function encode(array $key): string
    {
        return rtrim(strtr(base64_encode(json_encode($key, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /** @return array{int, int, int} */
    private static function decode(string $cursor): array
    {
        $key = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (! is_array($key) || count($key) !== 3 || array_filter($key, 'is_int') !== $key) {
            throw new ApiException(422, 'cursor.invalid', 'The cursor is not valid; start again without it.', ['cursor' => ['The cursor is not valid.']]);
        }

        return [$key[0], $key[1], $key[2]];
    }
}
