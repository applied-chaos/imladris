<?php

declare(strict_types=1);

namespace App\Search;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionPurpose;
use App\Actions\ActionVisibility;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Data\ObservationData;
use App\Data\SearchHitData;
use App\Data\SearchPage;
use App\Data\TimelineTimeData;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Evidence\Sensitivity;
use App\Http\Api\ApiException;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Investigations\Investigation;
use App\Models\Principal;
use App\Observations\ClockSkew\ClockSkewCorrection;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use App\Reviews\ReviewStates;
use App\Timeline\ObservationClasses;
use App\Vulnerabilities\Vulnerability;
use ArrayIterator;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Iterator;
use IteratorIterator;

/** PRD FR-13, ADR 0041, 0043, 0046, 0047. */
final class Search
{
    private const int LOOKUP_SCORE = 1_000_000_000;

    private const int IDENTIFIER_SCORE = 900_000_000;

    private const string OBSERVATION_SCORE = 'round(ts_rank_cd('.SearchVector::OBSERVATIONS.', '.SearchVector::QUERY.')::numeric * 1000000)::bigint';

    private const string ASSERTION_SCORE = 'round(ts_rank_cd('.SearchVector::ASSERTIONS.', '.SearchVector::QUERY.')::numeric * 1000000)::bigint';

    private const string EVIDENCE_SCORE = 'round(ts_rank_cd('.SearchVector::EVIDENCE.', '.SearchVector::QUERY.')::numeric * 1000000)::bigint';

    private const string VULNERABILITY_SCORE = 'round(ts_rank_cd('.SearchVector::VULNERABILITIES.', '.SearchVector::QUERY.')::numeric * 1000000)::bigint';

    private const string LOOKUP_SQL = '1000000000';

    /** @var Collection<int, Incident>|null */
    private ?Collection $visible = null;

    private ?Standing $standing = null;

    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    public function page(SearchFilter $filter, ?string $cursor, int $limit): SearchPage
    {
        $after = $cursor === null ? null : self::decode($cursor);
        $entity = $filter->entity;
        $identified = false;
        if ($filter->identifier !== null && $filter->namespace !== null) {
            $entity = app(Entities::class)->resolve($filter->namespace, $filter->identifier, $filter->at ?? Date::now());
            $identified = true;
        }
        if ($filter->matchesNothing || ($identified && $entity === null)) {
            return new SearchPage([], null);
        }

        $streams = [];
        foreach (SearchKind::cases() as $kind) {
            if (! $kind->searchedBy($filter)) {
                continue;
            }
            $streams[] = match ($kind) {
                SearchKind::Incident => $this->incidents($filter),
                SearchKind::Investigation => $this->investigations($filter),
                SearchKind::Observation => $this->observations($filter, $entity, $after),
                SearchKind::Assertion => $this->assertions($filter, $entity, $after),
                SearchKind::Action => $this->actions($filter, $entity, $after),
                SearchKind::Evidence => $this->evidence($filter, $after),
                SearchKind::Entity => $this->entities($filter, $entity, $after),
                SearchKind::Vulnerability => $this->vulnerabilities($filter, $after),
            };
        }

        $slice = [];
        $more = false;
        foreach ($this->merge($streams) as $ranked) {
            if ($after !== null && Ranked::compare($ranked->key(), $after) <= 0) {
                continue;
            }
            if (count($slice) === $limit) {
                $more = true;
                break;
            }
            $slice[] = $ranked;
        }

        return new SearchPage(
            array_map(static fn (Ranked $r): SearchHitData => $r->hit, $slice),
            $more && $slice !== [] ? self::encode($slice[array_key_last($slice)]->key()) : null,
        );
    }

    /**
     * The results of every kind as one list in rank order, read only as far as the caller consumes it. Each stream is already
     * in rank order, so the next result is the best of the streams' heads.
     *
     * @param  list<iterable<Ranked>>  $streams
     * @return Generator<int, Ranked>
     */
    private function merge(array $streams): Generator
    {
        $iterators = array_map(static fn (iterable $stream): Iterator => is_array($stream) ? new ArrayIterator($stream) : new IteratorIterator($stream), $streams);
        foreach ($iterators as $iterator) {
            $iterator->rewind();
        }
        while (true) {
            $best = null;
            foreach ($iterators as $index => $iterator) {
                if ($iterator->valid() && ($best === null || Ranked::compare($iterator->current()->key(), $iterators[$best]->current()->key()) < 0)) {
                    $best = $index;
                }
            }
            if ($best === null) {
                return;
            }
            yield $iterators[$best]->current();
            $iterators[$best]->next();
        }
    }

    /**
     * Reads `$query` a chunk at a time and turns each chunk into results, so a filter applied in PHP never starves a page.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  ordered, without a limit
     * @param  Closure(Collection<int, TModel>): list<Ranked>  $rank
     * @return Generator<int, Ranked>
     */
    private function chunked(Builder $query, Closure $rank): Generator
    {
        $chunk = max(1, config()->integer('search.chunk'));
        for ($offset = 0; ; $offset += $chunk) {
            $rows = (clone $query)->offset($offset)->limit($chunk)->get();
            foreach ($rank($rows) as $ranked) {
                yield $ranked;
            }
            if ($rows->count() < $chunk) {
                return;
            }
        }
    }

    /**
     * Keeps only the rows that rank after the cursor, in SQL, so a later page does not read the earlier ones.
     *
     * @param  Builder<*>  $query
     * @param  array{int, int, int}|null  $after
     * @param  literal-string  $score
     * @param  list<string>  $bindings  the placeholders in `$score`
     * @param  literal-string  $number
     */
    private function seek(Builder $query, ?array $after, SearchKind $kind, string $score, array $bindings, string $number): void
    {
        if ($after === null) {
            return;
        }
        [$afterScore, $afterOrder, $afterNumber] = $after;
        $order = $kind->order();
        $tie = match (true) {
            $order > $afterOrder => 'true',
            $order === $afterOrder => "{$number} > ?",
            default => 'false',
        };
        $query->whereRaw("(({$score}) < ? or (({$score}) = ? and {$tie}))", [...$bindings, $afterScore, ...$bindings, $afterScore, ...($order === $afterOrder ? [$afterNumber] : [])]);
    }

    /**
     * The SQL for a row's integer score and the placeholders in it, the same number `score()` reads back, so the ordering and the
     * seek cannot disagree with the results' own keys.
     *
     * @param  literal-string  $textScore  the score of a text match: one of the `*_SCORE` constants
     * @return array{literal-string, list<string>}
     */
    private function scoreSql(SearchFilter $filter, string $textScore): array
    {
        return match (true) {
            $filter->lookup !== null => [self::LOOKUP_SQL, []],
            $filter->text !== null => [$textScore, [$filter->text]],
            default => ['0', []],
        };
    }

    /**
     * @param  array{int, int, int}|null  $after
     * @return Generator<int, Ranked>
     */
    private function observations(SearchFilter $filter, ?Entity $entity, ?array $after): Generator
    {
        $visibility = ObservationVisibility::of($this->viewer);
        $query = ObservationListing::query($visibility, $filter->incident, entity: $entity)->select('observations.*');
        $text = $filter->lookup === null ? $filter->text : null;
        [$score, $bindings] = $this->scoreSql($filter, self::OBSERVATION_SCORE);
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } else {
            $this->ofType($query, $filter->type);
            $this->inWindowAllowingSkew($query, $filter);
            if ($text !== null) {
                $query->selectRaw("({$score}) as search_score", $bindings)
                    ->whereRaw(SearchVector::OBSERVATIONS.' @@ '.SearchVector::QUERY, [$text])
                    ->reorder()->orderByDesc('search_score')->orderBy('observations.reference_number');
                $this->withoutUnreadableContent($query);
            }
        }
        $this->seek($query, $after, SearchKind::Observation, $score, $bindings, 'observations.reference_number');
        $skew = new SkewLookup;

        return $this->chunked($query, function (Collection $found) use ($filter, $visibility, $text, $skew): array {
            $ranked = [];
            foreach ($found as $observation) {
                $data = ObservationData::forViewing($observation, $visibility, false, $skew);
                $class = $data->class_uid === null ? null : Vendor::class($data->class_uid);
                $type = $class->name ?? 'other';
                if (($text !== null && $data->content_withheld) || ($filter->lookup === null && ! $this->fits($filter, $type, $data->time->effective_earliest, $data->time->effective_latest))) {
                    continue;
                }
                $ranked[] = new Ranked(new SearchHitData(
                    SearchKind::Observation,
                    $data->id,
                    $data->reference,
                    $data->incident_reference,
                    $data->content_withheld ? null : ($data->summary ?? $data->class_name),
                    $data->content_withheld,
                    $this->matched($filter),
                    $type,
                    $data->class_name ?? 'Other',
                    new TimelineTimeData($data->time->effective_earliest, $data->time->effective_latest, $data->time->earliest, $data->time->latest, $data->time->source_timestamp, $data->time->skew),
                    null,
                    null,
                    null,
                    null,
                    $data->retraction !== null,
                ), $this->score($filter, $observation->getAttribute('search_score')));
            }

            return $ranked;
        });
    }

    /**
     * Narrows to the Observations of one `type` (an OCSF class name, or `other` for those with no known class).
     *
     * @param  Builder<Observation>  $query
     */
    private function ofType(Builder $query, ?string $type): void
    {
        ObservationClasses::for(null, $type)?->narrow($query);
    }

    /**
     * The time window on the raw interval, widened by the largest Clock-skew Correction so nothing a correction would move into
     * the window is lost; `fits` then judges the corrected time exactly.
     *
     * @param  Builder<Observation>  $query
     */
    private function inWindowAllowingSkew(Builder $query, SearchFilter $filter): void
    {
        if ($filter->from === null && $filter->to === null) {
            return;
        }
        $slack = ClockSkewCorrection::query()->max(DB::raw('abs(offset_seconds)'));
        $slack = is_numeric($slack) ? (int) $slack : 0;
        $filter->from === null || $query->whereRaw('coalesce(observations.occurred_latest, observations.occurred_earliest) >= ?', [$filter->from->subSeconds($slack)]);
        $filter->to === null || $query->whereRaw('coalesce(observations.occurred_earliest, observations.occurred_latest) <= ?', [$filter->to->addSeconds($slack)]);
    }

    /**
     * An Observation citing a Restricted Item is out of a text search for a caller who cannot read it, in the query, so the
     * candidates (and `truncated`) are exactly what they may see.
     *
     * @param  Builder<Observation>  $query
     */
    private function withoutUnreadableContent(Builder $query): void
    {
        $blocked = [];
        foreach ($this->readable(Capability::ObservationRead) as $incident) {
            EvidenceVisibility::of($this->viewer, $incident)->readsRestricted() || $blocked[] = $incident->id;
        }
        $blocked === [] || $query->whereNotExists(static fn (QueryBuilder $cited) => $cited->selectRaw('1')->from('observation_evidence')
            ->join('evidence_items', 'evidence_items.id', '=', 'observation_evidence.evidence_item_id')
            ->whereColumn('observation_evidence.observation_id', 'observations.id')
            ->where('evidence_items.sensitivity', Sensitivity::Restricted->value)
            ->whereIn('observations.incident_id', $blocked));
    }

    /**
     * @param  array{int, int, int}|null  $after
     * @return Generator<int, Ranked>
     */
    private function assertions(SearchFilter $filter, ?Entity $entity, ?array $after): Generator
    {
        $readable = $this->readable(Capability::AssertionRead);
        $query = Assertion::query()->select('assertions.*')->with('incident')
            ->join('assertion_revisions', 'assertion_revisions.id', '=', 'assertions.current_revision_id')
            ->whereIn('assertions.incident_id', array_map(static fn (Incident $i): string => $i->id, $readable))
            ->orderBy('assertions.reference_number');
        $filter->incident === null || $query->where('assertions.incident_id', $filter->incident->id);

        $text = $filter->lookup === null ? $filter->text : null;
        [$score, $bindings] = $this->scoreSql($filter, self::ASSERTION_SCORE);
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } else {
            $filter->type === null || $query->where('assertions.type', $filter->type);
            $filter->from === null || $query->whereRaw('coalesce(assertions.occurred_latest, assertions.occurred_earliest) >= ?', [$filter->from]);
            $filter->to === null || $query->whereRaw('coalesce(assertions.occurred_earliest, assertions.occurred_latest) <= ?', [$filter->to]);
            $filter->confidence === null || $query->whereExists(static fn (QueryBuilder $latest) => $latest->selectRaw('1')->from('assessments')
                ->whereColumn('assessments.assertion_revision_id', 'assertions.current_revision_id')
                ->where('assessments.confidence', $filter->confidence->value)
                ->whereRaw('assessments.recorded_at = (select max(newer.recorded_at) from assessments as newer where newer.assertion_revision_id = assessments.assertion_revision_id)'));
            if ($entity !== null) {
                $ids = $this->entityIds($entity);
                $query->where(static fn (Builder $about) => $about
                    ->whereIn(DB::raw("assertion_revisions.payload->'subject'->>'id'"), $ids)
                    ->orWhereIn(DB::raw("assertion_revisions.payload->'object'->>'id'"), $ids));
            }
            if ($filter->disposition !== null || $filter->reviewStatus !== null) {
                $states = new ReviewStates;
                $matching = [];
                foreach ($filter->incident === null ? $readable : [$filter->incident] as $incident) {
                    array_push($matching, ...$states->assertionIds($incident, $filter->disposition, $filter->reviewStatus));
                }
                $query->whereIn('assertions.id', $matching);
            }
        }
        if ($text !== null) {
            $query->selectRaw("({$score}) as search_score", $bindings)
                ->whereRaw(SearchVector::ASSERTIONS.' @@ '.SearchVector::QUERY, [$text])
                ->reorder()->orderByDesc('search_score')->orderBy('assertions.reference_number');
        }
        $this->seek($query, $after, SearchKind::Assertion, $score, $bindings, 'assertions.reference_number');

        return $this->chunked($query, function (Collection $heads) use ($filter): array {
            $scores = $heads->mapWithKeys(static fn (Assertion $a): array => [$a->id => $a->getAttribute('search_score')]);

            $ranked = [];
            foreach (AssertionPresenter::for($this->viewer)->assertions($heads) as $a) {
                $revision = $a->revision;
                $confidence = $a->assessment?->confidence;
                $ranked[] = new Ranked(new SearchHitData(
                    SearchKind::Assertion,
                    $a->id,
                    $a->reference,
                    $a->incident_reference,
                    $revision->statement,
                    false,
                    $this->matched($filter),
                    $revision->type->value,
                    Str::ucfirst(str_replace('_', ' ', $revision->type->value)),
                    new TimelineTimeData($revision->occurred->earliest, $revision->occurred->latest, $revision->occurred->earliest, $revision->occurred->latest, null, null),
                    $confidence,
                    $a->disposition,
                    $a->review_status,
                    null,
                    false,
                ), $this->score($filter, $scores->get($a->id)));
            }

            return $ranked;
        });
    }

    /**
     * @param  array{int, int, int}|null  $after
     * @return Generator<int, Ranked>
     */
    private function actions(SearchFilter $filter, ?Entity $entity, ?array $after): Generator
    {
        $purpose = $filter->lookup === null && $filter->type !== null ? ActionPurpose::tryFrom($filter->type) : null;
        if ($filter->lookup === null && $filter->type !== null && $purpose === null) {
            return $this->chunked(Action::query()->whereRaw('1 = 0'), static fn (): array => []);
        }
        $query = ActionListing::query(ActionVisibility::of($this->viewer), $filter->incident, $entity, purpose: $purpose);
        $filter->lookup === null || $query->whereIdOrReference($filter->lookup->value);
        $this->seek($query, $after, SearchKind::Action, $filter->lookup === null ? '0' : self::LOOKUP_SQL, [], 'actions.reference_number');

        return $this->chunked($query, function (Collection $found) use ($filter): array {
            $ranked = [];
            foreach (ActionPresenter::for($this->viewer)->current($found->all()) as $a) {
                if ($filter->lookup === null && ! $this->fits($filter, $a->purpose->value, $a->occurred_earliest, $a->occurred_latest)) {
                    continue;
                }
                $ranked[] = new Ranked(new SearchHitData(
                    SearchKind::Action,
                    $a->id,
                    $a->reference,
                    $a->incident_reference,
                    $a->summary,
                    false,
                    $this->matched($filter),
                    $a->purpose->value,
                    Str::ucfirst($a->purpose->value),
                    new TimelineTimeData($a->occurred_earliest, $a->occurred_latest, $a->occurred_earliest, $a->occurred_latest, $a->source_timestamp, null),
                    null,
                    null,
                    null,
                    $a->status,
                    false,
                ), $this->score($filter, null));
            }

            return $ranked;
        });
    }

    /**
     * @param  array{int, int, int}|null  $after
     * @return Generator<int, Ranked>
     */
    private function evidence(SearchFilter $filter, ?array $after): Generator
    {
        $groups = [];
        $byIncident = [];
        foreach ($this->readable(Capability::EvidenceReadDerived) as $incident) {
            $visibility = EvidenceVisibility::of($this->viewer, $incident);
            $byIncident[$incident->id] = $visibility;
            $group = (int) $visibility->seesOriginals().(int) $visibility->readsRestricted();
            $groups[$group][0] = $visibility;
            $groups[$group][1][] = $incident->id;
        }
        $text = $filter->lookup === null ? $filter->text : null;
        $query = EvidenceItem::query()->select('evidence_items.*')->with('incident')->orderBy('evidence_items.reference_number');
        $query->where(static function (Builder $any) use ($groups, $text): void {
            $any->whereRaw('1 = 0');
            foreach ($groups as [$visibility, $incidentIds]) {
                // A text match on a Restricted Item's path would tell a caller who may not read it what it holds.
                $any->orWhere(static fn (Builder $group) => $visibility->scope($group->whereIn('evidence_items.incident_id', $incidentIds))
                    ->when($text !== null && ! $visibility->readsRestricted(), static fn (Builder $q) => $q->where('evidence_items.sensitivity', Sensitivity::Standard->value)));
            }
        });
        $filter->incident === null || $query->where('evidence_items.incident_id', $filter->incident->id);

        [$score, $bindings] = $this->scoreSql($filter, self::EVIDENCE_SCORE);
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } elseif ($text !== null) {
            $query->selectRaw("({$score}) as search_score", $bindings)
                ->whereRaw(SearchVector::EVIDENCE.' @@ '.SearchVector::QUERY, [$text])
                ->reorder()->orderByDesc('search_score')->orderBy('evidence_items.reference_number');
        }
        $this->seek($query, $after, SearchKind::Evidence, $score, $bindings, 'evidence_items.reference_number');

        return $this->chunked($query, fn (Collection $found): array => array_values($found->map(fn (EvidenceItem $item): Ranked => new Ranked(new SearchHitData(
            SearchKind::Evidence,
            $item->id,
            $item->reference,
            $item->incident->reference,
            ($byIncident[$item->incident_id] ?? null)?->canReadMetadata($item) === true ? $item->original_path : null,
            false,
            $this->matched($filter),
            $item->sensitivity->value,
            Str::ucfirst($item->sensitivity->value),
            null,
            null,
            null,
            null,
            null,
            false,
        ), $this->score($filter, $item->getAttribute('search_score'))))->all()));
    }

    /**
     * @param  array{int, int, int}|null  $after
     * @return iterable<Ranked>
     */
    private function entities(SearchFilter $filter, ?Entity $identified, ?array $after): iterable
    {
        if (! $this->standing()->canAnywhere(Capability::EntityRead)) {
            return [];
        }
        $hit = fn (Entity $entity): Ranked => new Ranked(new SearchHitData(
            SearchKind::Entity,
            $entity->id,
            $entity->reference,
            null,
            $entity->current?->typed()->name,
            false,
            $identified !== null ? SearchMatch::Identifier : $this->matched($filter),
            $entity->current?->typed()->kind->value,
            Str::ucfirst($entity->current?->typed()->kind->value ?? 'entity'),
            null,
            null,
            null,
            null,
            null,
            false,
        ), $identified !== null ? self::IDENTIFIER_SCORE : $this->score($filter, null));

        if ($identified !== null) {
            return [$hit($identified->load('current'))];
        }
        $query = app(Entities::class)->listing(null, $filter->lookup === null ? $filter->text : null)->whereNull('entities.merged_into');
        $filter->lookup === null || $query->whereIdOrReference($filter->lookup->value);
        $this->seek($query, $after, SearchKind::Entity, $filter->lookup === null ? '0' : self::LOOKUP_SQL, [], 'entities.reference_number');

        return $this->chunked($query, static fn (Collection $found): array => array_values($found->map($hit)->all()));
    }

    /**
     * The shared catalogue, which belongs to no Incident: read with `vulnerability.read` on some Incident, like Entities.
     *
     * @param  array{int, int, int}|null  $after
     * @return iterable<Ranked>
     */
    private function vulnerabilities(SearchFilter $filter, ?array $after): iterable
    {
        if (! $this->standing()->canAnywhere(Capability::VulnerabilityRead)) {
            return [];
        }
        $query = Vulnerability::query()->select('vulnerabilities.*')->with('current')
            ->join('vulnerability_revisions', 'vulnerability_revisions.id', '=', 'vulnerabilities.current_revision_id');
        $text = $filter->lookup === null ? $filter->text : null;
        [$score, $bindings] = $this->scoreSql($filter, self::VULNERABILITY_SCORE);
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value)->orderBy('vulnerabilities.reference_number');
        } elseif ($text !== null) {
            $query->selectRaw("({$score}) as search_score", $bindings)
                ->whereRaw(SearchVector::VULNERABILITIES.' @@ '.SearchVector::QUERY, [$text])
                ->orderByDesc('search_score')->orderBy('vulnerabilities.reference_number');
        }
        $this->seek($query, $after, SearchKind::Vulnerability, $score, $bindings, 'vulnerabilities.reference_number');

        return $this->chunked($query, fn (Collection $found): array => array_values($found->map(function (Vulnerability $vulnerability) use ($filter): Ranked {
            $payload = $vulnerability->current?->typed();

            return new Ranked(new SearchHitData(
                SearchKind::Vulnerability, $vulnerability->id, $vulnerability->reference, null, $payload === null ? null : $payload->identifier.' '.$payload->title, false,
                $this->matched($filter), $vulnerability->kind->value, strtoupper($vulnerability->kind->value), null, null, null, null, null, false,
            ), $this->score($filter, $vulnerability->getAttribute('search_score')));
        })->all()));
    }

    /** @return list<Ranked> */
    private function incidents(SearchFilter $filter): array
    {
        $found = Incident::query()->visibleTo($this->viewer)->whereIdOrReference($filter->lookup->value ?? '')->get();
        $found = $found->filter(fn (Incident $incident): bool => ($filter->incident === null || $filter->incident->is($incident)));

        $ranked = $found->map(fn (Incident $incident): Ranked => new Ranked(new SearchHitData(
            SearchKind::Incident, $incident->id, $incident->reference, $incident->reference, $incident->title, false, SearchMatch::Reference,
            null, null, null, null, null, null, null, false,
        ), self::LOOKUP_SCORE))->all();

        return array_values($ranked);
    }

    /** @return list<Ranked> */
    private function investigations(SearchFilter $filter): array
    {
        $readable = $this->readable(Capability::InvestigationRead);
        $query = Investigation::query()->with(['incident', 'current'])->whereIn('incident_id', array_map(static fn (Incident $i): string => $i->id, $readable))->whereIdOrReference($filter->lookup->value ?? '');
        $filter->incident === null || $query->where('incident_id', $filter->incident->id);

        $ranked = $query->get()->map(fn (Investigation $investigation): Ranked => new Ranked(new SearchHitData(
            SearchKind::Investigation, $investigation->id, $investigation->reference, $investigation->incident->reference, $investigation->current?->typed()->question, false, SearchMatch::Reference,
            null, null, null, null, null, null, null, false,
        ), self::LOOKUP_SCORE))->all();

        return array_values($ranked);
    }

    /** Whether a record of this `type` and interval passes the `type` and time-window filters (a record with no known time is outside any window). */
    private function fits(SearchFilter $filter, string $type, ?string $earliest, ?string $latest): bool
    {
        if ($filter->type !== null && $filter->type !== $type) {
            return false;
        }
        if ($filter->from === null && $filter->to === null) {
            return true;
        }
        if ($earliest === null && $latest === null) {
            return false;
        }
        $start = CarbonImmutable::parse($earliest ?? $latest)->utc();
        $end = CarbonImmutable::parse($latest ?? $earliest)->utc();

        return ($filter->from === null || $end >= $filter->from) && ($filter->to === null || $start <= $filter->to);
    }

    private function matched(SearchFilter $filter): SearchMatch
    {
        return match (true) {
            $filter->lookup !== null => SearchMatch::Reference,
            $filter->text !== null => SearchMatch::Text,
            $filter->identifier !== null => SearchMatch::Identifier,
            default => SearchMatch::Filter,
        };
    }

    private function score(SearchFilter $filter, mixed $score): int
    {
        return match (true) {
            $filter->lookup !== null => self::LOOKUP_SCORE,
            $filter->text !== null && is_numeric($score) => (int) $score,
            default => 0,
        };
    }

    /**
     * The Entity and every Entity merged into it (ADR 0047 keeps redirects to one hop).
     *
     * @return list<string>
     */
    private function entityIds(Entity $entity): array
    {
        return array_values(Entity::query()->where('merged_into', $entity->id)->pluck('id')->push($entity->id)->map(static fn (mixed $id): string => is_string($id) ? $id : '')->all());
    }

    /**
     * The Incidents the caller may see on which they hold `$capability`.
     *
     * @return list<Incident>
     */
    private function readable(Capability $capability): array
    {
        $this->visible ??= Incident::query()->visibleTo($this->viewer)->get();
        $standing = $this->standing();

        return array_values($this->visible->filter(static fn (Incident $incident): bool => $standing->can($capability, $incident))->all());
    }

    private function standing(): Standing
    {
        return $this->standing ??= Standing::of($this->viewer);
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
