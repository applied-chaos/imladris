<?php

declare(strict_types=1);

namespace App\Search;

use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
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
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use App\Reviews\ReviewStates;
use App\Vulnerabilities\Vulnerability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Search across every Incident the caller may read (PRD FR-13, ADR 0041, 0043, 0046, 0047): a display reference or UUID, an
 * Entity Identifier at a time, PostgreSQL full-text over Observation summaries and fields, Assertion statements and Evidence
 * paths, and structured filters. A read-only projection that owns no rule about who sees what: each kind is read through that
 * kind's own seam (`ObservationVisibility`, `EvidenceVisibility`, `ActionVisibility`, `Standing`, `AssertionPresenter` and
 * `ReviewStates`), Observation times come from `SkewLookup`, and Entities are followed through `Entities::canonical()`.
 *
 * Nothing about a record the caller cannot see leaves this class: no hit, no snippet, no count (the page has no total, and
 * `truncated` is computed from visible candidates only). An Observation citing Restricted Evidence the caller may not read never
 * matches text, because a match would confirm what its content says. Built per request; never keep one in a singleton.
 */
final class Search
{
    /** Most candidates read of each kind; past it the page says `truncated`. */
    public const int CAP = 500;

    private const int LOOKUP_SCORE = 1_000_000_000;

    private const int IDENTIFIER_SCORE = 900_000_000;

    private const string RANK = 'ts_rank_cd(%s, '.SearchVector::QUERY.')';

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
            return new SearchPage([], false, null);
        }

        $ranked = [];
        $truncated = false;
        foreach (SearchKind::cases() as $kind) {
            if (! $kind->searchedBy($filter)) {
                continue;
            }
            [$found, $capped] = match ($kind) {
                SearchKind::Incident => $this->incidents($filter),
                SearchKind::Investigation => $this->investigations($filter),
                SearchKind::Observation => $this->observations($filter, $entity),
                SearchKind::Assertion => $this->assertions($filter, $entity),
                SearchKind::Action => $this->actions($filter, $entity),
                SearchKind::Evidence => $this->evidence($filter),
                SearchKind::Entity => $this->entities($filter, $entity),
                SearchKind::Vulnerability => $this->vulnerabilities($filter),
            };
            array_push($ranked, ...$found);
            $truncated = $truncated || $capped;
        }

        usort($ranked, static fn (Ranked $a, Ranked $b): int => Ranked::compare($a->key(), $b->key()));
        $remaining = $after === null ? $ranked : array_values(array_filter($ranked, static fn (Ranked $r): bool => Ranked::compare($r->key(), $after) > 0));
        $slice = array_slice($remaining, 0, $limit);

        return new SearchPage(
            array_map(static fn (Ranked $r): SearchHitData => $r->hit, $slice),
            $truncated,
            count($remaining) > $limit && $slice !== [] ? self::encode($slice[array_key_last($slice)]->key()) : null,
        );
    }

    /** @return array{list<Ranked>, bool} */
    private function observations(SearchFilter $filter, ?Entity $entity): array
    {
        $visibility = ObservationVisibility::of($this->viewer);
        $query = ObservationListing::query($visibility, $filter->incident, entity: $entity)->select('observations.*')->limit(self::CAP + 1);
        $text = $filter->lookup === null ? $filter->text : null;
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } elseif ($text !== null) {
            $query->selectRaw(sprintf(self::RANK, SearchVector::OBSERVATIONS).' as search_rank', [$text])
                ->whereRaw(SearchVector::OBSERVATIONS.' @@ '.SearchVector::QUERY, [$text])
                ->reorder()->orderByDesc('search_rank')->orderBy('observations.reference_number');
            $this->withoutUnreadableContent($query);
        }
        $found = $query->get();
        $skew = new SkewLookup;

        $ranked = [];
        foreach ($found->take(self::CAP) as $observation) {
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
            ), $this->score($filter, $observation->getAttribute('search_rank')));
        }

        return [$ranked, $found->count() > self::CAP];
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

    /** @return array{list<Ranked>, bool} */
    private function assertions(SearchFilter $filter, ?Entity $entity): array
    {
        $readable = $this->readable(Capability::AssertionRead);
        $query = Assertion::query()->select('assertions.*')->with('incident')
            ->join('assertion_revisions', 'assertion_revisions.id', '=', 'assertions.current_revision_id')
            ->whereIn('assertions.incident_id', array_map(static fn (Incident $i): string => $i->id, $readable))
            ->orderBy('assertions.reference_number')->limit(self::CAP + 1);
        $filter->incident === null || $query->where('assertions.incident_id', $filter->incident->id);

        $text = $filter->lookup === null ? $filter->text : null;
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } else {
            $filter->type === null || $query->where('assertions.type', $filter->type);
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
            $query->selectRaw(sprintf(self::RANK, SearchVector::ASSERTIONS).' as search_rank', [$text])
                ->whereRaw(SearchVector::ASSERTIONS.' @@ '.SearchVector::QUERY, [$text])
                ->reorder()->orderByDesc('search_rank')->orderBy('assertions.reference_number');
        }
        $found = $query->get();
        $heads = $found->take(self::CAP);
        $ranks = $heads->mapWithKeys(static fn (Assertion $a): array => [$a->id => $a->getAttribute('search_rank')]);

        $ranked = [];
        foreach (AssertionPresenter::for($this->viewer)->assertions($heads) as $a) {
            $revision = $a->revision;
            $confidence = $a->assessment?->confidence;
            if ($filter->lookup === null
                && (! $this->fits($filter, $revision->type->value, $revision->occurred->earliest, $revision->occurred->latest)
                    || ($filter->confidence !== null && $confidence !== $filter->confidence))) {
                continue;
            }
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
            ), $this->score($filter, $ranks->get($a->id)));
        }

        return [$ranked, $found->count() > self::CAP];
    }

    /** @return array{list<Ranked>, bool} */
    private function actions(SearchFilter $filter, ?Entity $entity): array
    {
        $query = ActionListing::query(ActionVisibility::of($this->viewer), $filter->incident, $entity)->limit(self::CAP + 1);
        $filter->lookup === null || $query->whereIdOrReference($filter->lookup->value);
        $found = $query->get();

        $ranked = [];
        foreach (ActionPresenter::for($this->viewer)->current($found->take(self::CAP)->all()) as $a) {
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

        return [$ranked, $found->count() > self::CAP];
    }

    /** @return array{list<Ranked>, bool} */
    private function evidence(SearchFilter $filter): array
    {
        $groups = [];
        foreach ($this->readable(Capability::EvidenceReadDerived) as $incident) {
            $visibility = EvidenceVisibility::of($this->viewer, $incident);
            $group = (int) $visibility->seesOriginals().(int) $visibility->readsRestricted();
            $groups[$group][0] = $visibility;
            $groups[$group][1][] = $incident->id;
        }
        $text = $filter->lookup === null ? $filter->text : null;
        $query = EvidenceItem::query()->select('evidence_items.*')->with('incident')->orderBy('evidence_items.reference_number')->limit(self::CAP + 1);
        $query->where(static function (Builder $any) use ($groups, $text): void {
            $any->whereRaw('1 = 0');
            foreach ($groups as [$visibility, $incidentIds]) {
                // A text match on a Restricted Item's path would tell a caller who may not read it what it holds.
                $any->orWhere(static fn (Builder $group) => $visibility->scope($group->whereIn('evidence_items.incident_id', $incidentIds))
                    ->when($text !== null && ! $visibility->readsRestricted(), static fn (Builder $q) => $q->where('evidence_items.sensitivity', Sensitivity::Standard->value)));
            }
        });
        $filter->incident === null || $query->where('evidence_items.incident_id', $filter->incident->id);

        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value);
        } elseif ($text !== null) {
            $query->selectRaw(sprintf(self::RANK, SearchVector::EVIDENCE).' as search_rank', [$text])
                ->whereRaw(SearchVector::EVIDENCE.' @@ '.SearchVector::QUERY, [$text])
                ->reorder()->orderByDesc('search_rank')->orderBy('evidence_items.reference_number');
        }
        $found = $query->get();

        $ranked = $found->take(self::CAP)->map(fn (EvidenceItem $item): Ranked => new Ranked(new SearchHitData(
            SearchKind::Evidence,
            $item->id,
            $item->reference,
            $item->incident->reference,
            $item->original_path,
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
        ), $this->score($filter, $item->getAttribute('search_rank'))))->all();

        return [array_values($ranked), $found->count() > self::CAP];
    }

    /** @return array{list<Ranked>, bool} */
    private function entities(SearchFilter $filter, ?Entity $identified): array
    {
        if (! $this->standing()->canAnywhere(Capability::EntityRead)) {
            return [[], false];
        }
        if ($identified !== null) {
            $found = collect([$identified->load('current')]);
        } else {
            $query = app(Entities::class)->listing(null, $filter->lookup === null ? $filter->text : null)->whereNull('entities.merged_into')->limit(self::CAP + 1);
            $filter->lookup === null || $query->whereIdOrReference($filter->lookup->value);
            $found = $query->get();
        }

        $ranked = $found->take(self::CAP)->map(fn (Entity $entity): Ranked => new Ranked(new SearchHitData(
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
        ), $identified !== null ? self::IDENTIFIER_SCORE : $this->score($filter, null)))->all();

        return [array_values($ranked), $found->count() > self::CAP];
    }

    /**
     * The shared catalogue, which belongs to no Incident: read with `vulnerability.read` on some Incident, like Entities.
     *
     * @return array{list<Ranked>, bool}
     */
    private function vulnerabilities(SearchFilter $filter): array
    {
        if (! $this->standing()->canAnywhere(Capability::VulnerabilityRead)) {
            return [[], false];
        }
        $query = Vulnerability::query()->select('vulnerabilities.*')->with('current')
            ->join('vulnerability_revisions', 'vulnerability_revisions.id', '=', 'vulnerabilities.current_revision_id')->limit(self::CAP + 1);
        $text = $filter->lookup === null ? $filter->text : null;
        if ($filter->lookup !== null) {
            $query->whereIdOrReference($filter->lookup->value)->orderBy('vulnerabilities.reference_number');
        } elseif ($text !== null) {
            $query->selectRaw(sprintf(self::RANK, SearchVector::VULNERABILITIES).' as search_rank', [$text])
                ->whereRaw(SearchVector::VULNERABILITIES.' @@ '.SearchVector::QUERY, [$text])
                ->orderByDesc('search_rank')->orderBy('vulnerabilities.reference_number');
        }
        $found = $query->get();

        $ranked = $found->take(self::CAP)->map(function (Vulnerability $vulnerability) use ($filter): Ranked {
            $payload = $vulnerability->current?->typed();

            return new Ranked(new SearchHitData(
                SearchKind::Vulnerability, $vulnerability->id, $vulnerability->reference, null, $payload === null ? null : $payload->identifier.' '.$payload->title, false,
                $this->matched($filter), $vulnerability->kind->value, strtoupper($vulnerability->kind->value), null, null, null, null, null, false,
            ), $this->score($filter, $vulnerability->getAttribute('search_rank')));
        })->all();

        return [array_values($ranked), $found->count() > self::CAP];
    }

    /** @return array{list<Ranked>, bool} */
    private function incidents(SearchFilter $filter): array
    {
        $found = Incident::query()->visibleTo($this->viewer)->whereIdOrReference($filter->lookup->value ?? '')->get();
        $found = $found->filter(fn (Incident $incident): bool => ($filter->incident === null || $filter->incident->is($incident)));

        $ranked = $found->map(fn (Incident $incident): Ranked => new Ranked(new SearchHitData(
            SearchKind::Incident, $incident->id, $incident->reference, $incident->reference, $incident->title, false, SearchMatch::Reference,
            null, null, null, null, null, null, null, false,
        ), self::LOOKUP_SCORE))->all();

        return [array_values($ranked), false];
    }

    /** @return array{list<Ranked>, bool} */
    private function investigations(SearchFilter $filter): array
    {
        $readable = $this->readable(Capability::InvestigationRead);
        $query = Investigation::query()->with(['incident', 'current'])->whereIn('incident_id', array_map(static fn (Incident $i): string => $i->id, $readable))->whereIdOrReference($filter->lookup->value ?? '');
        $filter->incident === null || $query->where('incident_id', $filter->incident->id);

        $ranked = $query->get()->map(fn (Investigation $investigation): Ranked => new Ranked(new SearchHitData(
            SearchKind::Investigation, $investigation->id, $investigation->reference, $investigation->incident->reference, $investigation->current?->typed()->question, false, SearchMatch::Reference,
            null, null, null, null, null, null, null, false,
        ), self::LOOKUP_SCORE))->all();

        return [array_values($ranked), false];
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

    private function score(SearchFilter $filter, mixed $rank): int
    {
        return match (true) {
            $filter->lookup !== null => self::LOOKUP_SCORE,
            $filter->text !== null && is_numeric($rank) => (int) round((float) $rank * 1_000_000),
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
