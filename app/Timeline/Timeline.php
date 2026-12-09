<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionRevision;
use App\Actions\ActionVisibility;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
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
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use App\Reviews\SupportChain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The master timeline of one Incident: a read-only projection of its Observations, Assertions and Actions, and the one place
 * that unions them (ADR 0046 for time, 0041 for `as_of`, 0043 for visibility). It reads each kind through that kind's own
 * visibility and presenter, so Observation times are skew-corrected through `SkewLookup`, Restricted content is withheld exactly
 * as an Observation read withholds it, and Assertions carry the review state `ReviewStates` derives. Nothing is stored.
 *
 * A kind the caller may not read is simply absent. Built per request; never keep one in a singleton.
 */
final class Timeline
{
    /** Most records of each kind read for one Incident; past it the page says `truncated`. */
    public const int CAP = 5000;

    public const int UNKNOWN_CAP = 200;

    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    /**
     * One page of the timeline. `$cursor` is the `next_cursor` of the previous page; `$limit` counts placed items.
     */
    public function page(Incident $incident, TimelineFilter $filter, ?string $cursor, int $limit): TimelinePage
    {
        [$items, $truncated] = $this->items($incident, $filter);

        $placed = array_values(array_filter($items, static fn (TimelineItemData $i): bool => self::instant($i) !== null));
        usort($placed, static fn (TimelineItemData $a, TimelineItemData $b): int => self::key($a) <=> self::key($b));
        $placed = array_values(array_filter($placed, fn (TimelineItemData $i): bool => $this->overlaps($i, $filter)));

        $after = $cursor === null ? null : self::decode($cursor);
        $remaining = $after === null ? $placed : array_values(array_filter($placed, static fn (TimelineItemData $i): bool => self::key($i) > $after));
        $slice = array_slice($remaining, 0, $limit);
        $more = count($remaining) > $limit;

        $unknown = [];
        if ($cursor === null) {
            $unknown = array_values(array_filter($items, static fn (TimelineItemData $i): bool => self::instant($i) === null));
            usort($unknown, static fn (TimelineItemData $a, TimelineItemData $b): int => self::key($a) <=> self::key($b));
        }

        return new TimelinePage(
            $slice,
            array_slice($unknown, 0, self::UNKNOWN_CAP),
            count($unknown) > self::UNKNOWN_CAP,
            $truncated,
            $more && $slice !== [] ? self::encode(self::key($slice[array_key_last($slice)])) : null,
        );
    }

    /**
     * Every item that passes the filter except the time window, unsorted.
     *
     * @return array{list<TimelineItemData>, bool} the items, and whether any kind hit `CAP`
     */
    private function items(Incident $incident, TimelineFilter $filter): array
    {
        $entity = $filter->entity === null ? null : app(Entities::class)->canonical($filter->entity);
        $assertionOnly = $filter->confidence !== null || $filter->reviewStatus !== null;
        $items = [];
        $truncated = false;

        foreach ([ItemKind::Observation, ItemKind::Assertion, ItemKind::Action] as $kind) {
            if (($filter->kind !== null && $filter->kind !== $kind) || ($assertionOnly && $kind !== ItemKind::Assertion)) {
                continue;
            }
            [$found, $capped] = match ($kind) {
                ItemKind::Observation => $this->observations($incident, $entity, $filter),
                ItemKind::Assertion => $this->assertions($incident, $entity, $filter),
                ItemKind::Action => $this->actions($incident, $entity, $filter),
            };
            $truncated = $truncated || $capped;
            array_push($items, ...array_filter($found, fn (TimelineItemData $i): bool => $this->matches($i, $filter)));
        }

        return [$items, $truncated];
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

    /** @return array{list<TimelineItemData>, bool} */
    private function observations(Incident $incident, ?Entity $entity, TimelineFilter $filter): array
    {
        $visibility = ObservationVisibility::of($this->viewer);
        $query = ObservationListing::query($visibility, $incident, entity: $entity)->limit(self::CAP + 1);
        $filter->asOf === null || $query->where('observations.imported_at', '<=', $filter->asOf);
        $found = $query->get();
        $skew = new SkewLookup;

        $items = [];
        foreach ($found->take(self::CAP) as $observation) {
            $data = ObservationData::forViewing($observation, $visibility, false, $skew);
            $class = $data->class_uid === null ? null : Vendor::class($data->class_uid);
            $retracted = $data->retraction !== null && ($filter->asOf === null || self::parse($data->retraction->retracted_at) <= $filter->asOf);
            $items[] = new TimelineItemData(
                ItemKind::Observation,
                $data->id,
                $data->reference,
                $data->incident_reference,
                TrackMap::observation($class),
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

        return [$items, $found->count() > self::CAP];
    }

    /** @return array{list<TimelineItemData>, bool} */
    private function assertions(Incident $incident, ?Entity $entity, TimelineFilter $filter): array
    {
        if (! Standing::of($this->viewer)->can(Capability::AssertionRead, $incident)) {
            return [[], false];
        }

        $query = Assertion::query()->with('incident')->where('incident_id', $incident->id)->orderBy('reference_number')->limit(self::CAP + 1);
        $filter->asOf === null || $query->where('created_at', '<=', $filter->asOf);
        $heads = $query->get();
        $shown = AssertionPresenter::for($this->viewer)->assertions($heads->take(self::CAP), $filter->asOf);
        if ($entity !== null) {
            /** @var list<string> $means */
            $means = array_values(Entity::query()->where('merged_into', $entity->id)->pluck('id')->push($entity->id)->all());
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

        $items = array_map(static function (AssertionData $a) use ($evidence): TimelineItemData {
            $revision = $a->revision;
            $entities = [];
            foreach ([['subject', $revision->subject], ['object', $revision->object]] as [$role, $ref]) {
                $ref === null || $ref->kind !== SubjectKind::Entity || $entities[] = new TimelineEntityData($ref->id, $ref->reference, $ref->name, $role);
            }

            return new TimelineItemData(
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
        }, $shown);

        return [$items, $heads->count() > self::CAP];
    }

    /** @return array{list<TimelineItemData>, bool} */
    private function actions(Incident $incident, ?Entity $entity, TimelineFilter $filter): array
    {
        $query = ActionListing::query(ActionVisibility::of($this->viewer), $incident, $entity)->limit(self::CAP + 1);
        $filter->asOf === null || $query->where('actions.created_at', '<=', $filter->asOf);
        $found = $query->get();
        $presenter = ActionPresenter::for($this->viewer);

        $shown = [];
        foreach ($found->take(self::CAP) as $action) {
            if ($filter->asOf === null) {
                $shown[] = $presenter->current([$action])[0];

                continue;
            }
            $revision = $action->revisionAsOf($filter->asOf);
            $revision instanceof ActionRevision && $shown[] = $presenter->at($action, $revision->load('author'));
        }

        $items = array_map(static fn (ActionData $a): TimelineItemData => new TimelineItemData(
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

        return [$items, $found->count() > self::CAP];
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
