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
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Observations\RelationshipType;
use App\Observations\Verdict;
use App\Observations\VerdictPresenter;
use App\Observations\VerdictValue;
use App\Records\Markings;
use App\Records\ReviewState;
use App\Timeline\EventLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The Observation pages' data, built from the services the API controllers use. */
final class ObservationPages
{
    public function __construct(
        private readonly ObservationPresenter $presenter,
        private readonly VerdictPresenter $verdicts,
        private readonly Observations $observations,
    ) {}

    public function list(IncidentAccess $access, ?Kind $kind, string $search, int $offset, int $limit, bool $showMerged, ?ReviewState $state, ?VerdictValue $verdict): ObservationListPageData
    {
        $incident = $access->incident;
        $base = fn (): Builder => Observation::query()->where('incident_id', $incident->id);
        $kindCounts = [];
        foreach ($base()->live()->select('kind', DB::raw('count(*) as n'))->groupBy('kind')->get() as $row) {
            $kindCounts[$row->kind->value] = is_numeric($row->getAttribute('n')) ? (int) $row->getAttribute('n') : 0;
        }

        $query = ($showMerged ? $base() : $base()->live())
            ->when($kind !== null, static fn (Builder $q) => $q->where('kind', $kind))
            ->when($state !== null, static fn (Builder $q) => $q->where('review_state', $state))
            ->when($verdict !== null, static fn (Builder $q) => $q->whereIn('id', Verdict::query()->select('observation_id')
                ->where('verdict', $verdict?->value)->where('review_state', '!=', ReviewState::Rejected->value)))
            ->when($search !== '', static function (Builder $q) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(static fn (Builder $w) => $w->whereRaw('lower(code) like ?', [$like])
                    ->orWhereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(natural_key) like ?', [$like]));
            });
        $total = (clone $query)->count();
        $page = $query->orderBy('position')->offset($offset)->limit($limit)->get();
        $proposed = $base()->live()->where('review_state', ReviewState::Proposed);

        return new ObservationListPageData(
            $this->rows(array_values($page->all())),
            $total,
            $offset,
            $limit,
            $search,
            $kind,
            $state,
            $verdict,
            $kindCounts,
            array_sum($kindCounts),
            (clone $proposed)->count(),
            self::text((clone $proposed)->orderBy('position')->value('code')),
            $base()->whereNotNull('merged_into_id')->count(),
            $showMerged,
            $access->role->atLeast(Role::Analyst),
        );
    }

    public function show(IncidentAccess $access, Principal $viewer, string $code): ObservationPageData
    {
        $observation = $this->observations->find($access->incident, $code, tombstones: true);
        $verdicts = Verdict::query()->where('observation_id', $observation->id)->orderBy('code')->get();
        $children = Observation::query()->live()->where('incident_id', $access->incident->id)->where(static fn (Builder $q) => $q->where('host_id', $observation->id))->orderBy('position')->get();
        $person = $viewer->kind === PrincipalKind::Human;
        $marking = Markings::of([$observation])[$observation->id];

        return new ObservationPageData(
            $this->presenter->detail($observation, $viewer),
            $this->verdicts->verdicts(array_values($verdicts->all()), $viewer),
            $this->rows(array_values($children->all())),
            $marking->tlp,
            $marking->pap,
            $observation->tlp === null,
            $observation->pap === null,
            $access->role->atLeast(Role::Analyst),
            $person && $access->role->atLeast(Role::Analyst) && $observation->merged_into_id === null,
        );
    }

    /** The New Observation page, or Add Verdict when `$code` names the Observation. */
    public function form(IncidentAccess $access, Principal $viewer, ?string $code): ObservationFormData
    {
        $incident = $access->incident;
        $live = Observation::query()->live()->where('incident_id', $incident->id)->orderBy('position')->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(Evidence::query()->where('incident_id', $incident->id)->get()->map(static fn (Evidence $e): string => $e->id)->all()));
        $evidence = Evidence::query()->where('incident_id', $incident->id)->citable()->whereNotIn('id', $hidden)->orderBy('code')->get();
        $subject = $code === null ? null : $this->observations->find($incident, $code);
        $agentVerdict = $subject === null ? null : Verdict::query()->where('observation_id', $subject->id)->where('review_state', ReviewState::Proposed)
            ->whereHas('author', static fn (Builder $q) => $q->where('kind', PrincipalKind::Agent))->orderBy('code')->value('code');

        return new ObservationFormData(
            array_values($live->map(static fn (Observation $o): ObservationChoiceData => new ObservationChoiceData($o->code, $o->kind, $o->name))->all()),
            array_values($evidence->map(static fn (Evidence $e): EvidenceChoiceData => new EvidenceChoiceData($e->code, $e->title, $e->sha256))->all()),
            array_values(array_map(static fn (RelationshipType $t): string => $t->value, array_filter(RelationshipType::cases(), static fn (RelationshipType $t): bool => $t !== RelationshipType::DuplicateOf))),
            $subject === null ? null : $this->presenter->observation($subject),
            is_string($agentVerdict) ? $agentVerdict : null,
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
            is_numeric($events[$o->id] ?? 0) ? (int) ($events[$o->id] ?? 0) : 0,
            $o->tlp === null,
            $o->pap === null,
        ), $items, $views);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
