<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\EvidenceChoiceData;
use App\Data\ObservationChoiceData;
use App\Data\ObservationData;
use App\Data\ObservationFormData;
use App\Data\ObservationListPageData;
use App\Data\ObservationPageData;
use App\Data\ObservationRowData;
use App\Data\ReachData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Filters\FilterException;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationFilters;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Observations\Reach;
use App\Observations\Relationship;
use App\Observations\RelationshipType;
use App\Observations\Verdict;
use App\Observations\VerdictValue;
use App\Records\Markings;
use App\Records\ReviewState;
use App\Support\Scalar;
use App\Timeline\EventLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The Observation pages' data, built from the services the API controllers use. */
final class ObservationPages
{
    public function __construct(
        private readonly ObservationPresenter $presenter,
        private readonly Observations $observations,
    ) {}

    public function list(IncidentAccess $access, Principal $viewer, ?Kind $kind, string $search, string $filter, int $offset, int $limit, bool $showMerged, ?ReviewState $state, ?VerdictValue $verdict): ObservationListPageData
    {
        $incident = $access->incident;
        $registry = ObservationFilters::registry();
        $base = fn (): Builder => Observation::query()->where('incident_id', $incident->id);
        $kindCounts = [];
        foreach ($base()->live()->select('kind', DB::raw('count(*) as n'))->groupBy('kind')->get() as $row) {
            $kindCounts[$row->kind->value] = Scalar::int($row->getAttribute('n'));
        }

        $query = ($showMerged || ! ObservationFilters::hidesMerged($filter) ? $base() : $base()->live())
            ->when($kind !== null, static fn (Builder $q) => $q->where('kind', $kind))
            ->when($state !== null, static fn (Builder $q) => $q->where('review_state', $state))
            ->when($verdict !== null, static fn (Builder $q) => $q->whereIn('id', Verdict::query()->select('observation_id')
                ->where('verdict', $verdict?->value)->where('review_state', '!=', ReviewState::Rejected->value)))
            ->when($search !== '', static fn (Builder $q) => $registry->text($q, $search));
        $filterError = null;
        try {
            $registry->apply($query, $filter);
        } catch (FilterException $e) {
            $filterError = $e->getMessage();
            $query->whereRaw('false');
        }
        $total = (clone $query)->count();
        $page = $query->orderBy('position')->offset($offset)->limit($limit)->get();
        $proposed = $base()->live()->where('review_state', ReviewState::Proposed);

        return new ObservationListPageData(
            $this->rows(array_values($page->all())),
            $total,
            $offset,
            $limit,
            $search,
            $filter,
            $filterError,
            $kind,
            $state,
            $verdict,
            $kindCounts,
            array_sum($kindCounts),
            (clone $proposed)->count(),
            self::text((clone $proposed)->orderBy('position')->value('code')),
            $base()->whereNotNull('merged_into_id')->count(),
            $showMerged,
            Capabilities::of($access, $viewer)->write(),
        );
    }

    public function show(IncidentAccess $access, Principal $viewer, string $code, bool $includeProposed = false): ObservationPageData
    {
        $observation = $this->observations->find($access->incident, $code, tombstones: true);
        $children = $this->children($access, $observation);
        $installs = $this->installs($access, $observation);
        $caps = Capabilities::of($access, $viewer);
        $marking = Markings::of([$observation])[$observation->id];

        return new ObservationPageData(
            $this->presenter->detail($observation, $viewer),
            $this->rows($children),
            $this->rows($installs),
            $this->reach($access, $observation, $includeProposed),
            $marking->tlp,
            $marking->pap,
            $observation->tlp === null,
            $observation->pap === null,
            $caps->write(),
            $caps->writeAsPerson() && $observation->merged_into_id === null,
        );
    }

    /** @return list<Observation> */
    private function children(IncidentAccess $access, Observation $observation): array
    {
        $query = Observation::query()->live()->where('incident_id', $access->incident->id)->orderBy('position');
        if ($observation->kind === Kind::Software) {
            $named = DB::table('observation_references')->where('field', 'software')->where('referenced_id', $observation->id)->pluck('observation_id');

            return array_values($query->whereKey($named)->get()->all());
        }

        return array_values($query->where('host_id', $observation->id)->get()->all());
    }

    /** @return list<ReachData> */
    private function reach(IncidentAccess $access, Observation $observation, bool $includeProposed): array
    {
        $allowed = $includeProposed ? [ReviewState::Accepted, ReviewState::Proposed] : [ReviewState::Accepted];

        return array_values(array_filter(
            Reach::of($access->incident, $allowed),
            static fn (ReachData $r): bool => match ($observation->kind) {
                Kind::Host => $r->host === $observation->code,
                Kind::Exposure => $r->exposure === $observation->code,
                Kind::Software => $r->software === $observation->code,
                default => false,
            },
        ));
    }

    /** @return list<Observation> */
    private function installs(IncidentAccess $access, Observation $observation): array
    {
        [$own, $other] = match ($observation->kind) {
            Kind::Host => ['target_id', 'source_id'],
            Kind::Software => ['source_id', 'target_id'],
            default => [null, null],
        };
        if ($own === null || $other === null) {
            return [];
        }
        $ids = Relationship::query()->where('incident_id', $access->incident->id)->where('type', RelationshipType::InstalledOn)->where($own, $observation->id)->pluck($other);

        return array_values(Observation::query()->live()->where('incident_id', $access->incident->id)->whereKey($ids)->orderBy('position')->get()->all());
    }

    /** The New Observation page's pickers. */
    public function form(IncidentAccess $access, Principal $viewer): ObservationFormData
    {
        $incident = $access->incident;
        $live = Observation::query()->live()->where('incident_id', $incident->id)->orderBy('position')->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(Evidence::query()->where('incident_id', $incident->id)->get()->map(static fn (Evidence $e): string => $e->id)->all()));
        $evidence = Evidence::query()->where('incident_id', $incident->id)->citable()->whereNotIn('id', $hidden)->orderBy('code')->get();

        return new ObservationFormData(
            ObservationChoiceData::many($live),
            array_values($evidence->map(static fn (Evidence $e): EvidenceChoiceData => new EvidenceChoiceData($e->code, $e->title, $e->sha256))->all()),
            array_values(array_filter(RelationshipType::cases(), static fn (RelationshipType $t): bool => $t !== RelationshipType::DuplicateOf)),
            $viewer->kind === PrincipalKind::Agent,
        );
    }

    /**
     * @param  list<Observation>  $items
     * @return list<ObservationRowData>
     */
    private function rows(array $items): array
    {
        $views = $this->presenter->observations($items);
        $ids = array_map(static fn (Observation $o): string => $o->id, $items);
        $severity = [VerdictValue::Malicious->value => 3, VerdictValue::Suspicious->value => 2, VerdictValue::Benign->value => 1, VerdictValue::Unknown->value => 0];
        $worst = [];
        foreach (Verdict::query()->whereIn('observation_id', $ids)->where('review_state', '!=', ReviewState::Rejected)->get() as $verdict) {
            $current = $worst[$verdict->observation_id] ?? null;
            if ($current === null || $severity[$verdict->verdict->value] > $severity[$current->value]) {
                $worst[$verdict->observation_id] = $verdict->verdict;
            }
        }
        $events = EventLink::query()->whereIn('observation_id', $ids)->select('observation_id', DB::raw('count(*) as n'))->groupBy('observation_id')->pluck('n', 'observation_id');

        return array_map(static fn (Observation $o, ObservationData $view): ObservationRowData => new ObservationRowData(
            $view,
            $worst[$o->id] ?? null,
            Scalar::int($events[$o->id] ?? 0),
            $o->tlp === null,
            $o->pap === null,
        ), $items, $views);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
