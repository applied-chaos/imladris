<?php

declare(strict_types=1);

namespace App\Estate;

use App\Assertions\Assertion;
use App\Assertions\AssertionRevision;
use App\Assertions\AssertionType;
use App\Data\EntityData;
use App\Data\EstateAssertionData;
use App\Data\EstatePage;
use App\Data\EstateRowData;
use App\Data\EstateStateData;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Reviews\Disposition;
use App\Reviews\ReviewState;
use App\Reviews\ReviewStates;
use App\Reviews\ReviewStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The Estate overview (ADR 0045, FR-12): every Entity with, per dimension, the latest accepted State Assertion (`unknown` when none)
 * and the proposals waiting for review shown apart. Estate-wide like Entities, so it counts the State Assertions of every Incident the
 * caller holds `assertion.read` on. Disposition and review status come from `ReviewStates`, never recomputed; a merged Entity's State
 * Assertions count for the Entity it was merged into (ADR 0047). The queries do not grow with the number of Entities. Built per request.
 */
final class EstateOverview
{
    private ?EstateReadings $readings = null;

    /** @var list<Incident> */
    private readonly array $incidents;

    private function __construct(private readonly Principal $viewer, private readonly EstateFilter $filter, private readonly Entities $entities)
    {
        $standing = Standing::of($viewer);
        $readable = Incident::query()->visibleTo($viewer)->get()->filter(static fn (Incident $incident): bool => $standing->can(Capability::AssertionRead, $incident))->values()->all();
        assert(array_is_list($readable));
        if ($filter->incident !== null) {
            $wanted = $filter->incident->id;
            $chosen = array_values(array_filter($readable, static fn (Incident $incident): bool => $incident->id === $wanted));
            $chosen !== [] || throw new ApiException(403, 'incident.forbidden', 'You cannot read Assertions in that Incident.');
            $readable = $chosen;
        }
        $this->incidents = $readable;
    }

    /** @throws ApiException 403 when the filter names an Incident the caller cannot read Assertions in */
    public static function for(Principal $viewer, EstateFilter $filter, Entities $entities): self
    {
        return new self($viewer, $filter, $entities);
    }

    public function page(Request $request): EstatePage
    {
        $readings = $this->readings();
        $page = CursorPage::of($this->listing($readings), $request, static fn (Entity $entity): EstateRowData => self::row($entity, $readings));

        return new EstatePage($page['data'], $page['next_cursor']);
    }

    /** @return Builder<Entity> */
    private function listing(EstateReadings $readings): Builder
    {
        $query = $this->entities->listing($this->filter->kind, $this->filter->text)->whereNull('entities.merged_into');
        foreach ($this->filter->readings as [$dimension, $value]) {
            $value === StateValue::Unknown
                ? $query->whereNotIn('entities.id', $readings->entitiesWithCurrent($dimension))
                : $query->whereIn('entities.id', $readings->entitiesReading($dimension, $value));
        }
        if ($this->filter->pending) {
            $query->whereIn('entities.id', $readings->entitiesWithPending());
        }

        return $query;
    }

    private static function row(Entity $entity, EstateReadings $readings): EstateRowData
    {
        return new EstateRowData(EntityData::fromEntity($entity), array_map(
            static function (StateDimension $dimension) use ($entity, $readings): EstateStateData {
                $current = $readings->current($entity->id, $dimension);

                return new EstateStateData(
                    $dimension,
                    $readings->value($entity->id, $dimension),
                    $current === null ? null : EstateAssertionData::fromReading($current),
                    array_map(EstateAssertionData::fromReading(...), $readings->pending($entity->id, $dimension)),
                );
            },
            StateDimension::cases(),
        ));
    }

    private function readings(): EstateReadings
    {
        return $this->readings ??= $this->read();
    }

    private function read(): EstateReadings
    {
        $heads = Assertion::query()->where('type', AssertionType::EntityState->value)->where('withdrawn', false)
            ->whereIn('incident_id', array_map(static fn (Incident $incident): string => $incident->id, $this->incidents))
            ->with('incident')->get()->keyBy('id');
        /** @var Collection<int, AssertionRevision> $revisions */
        $revisions = AssertionRevision::query()->with('author')->whereIn('id', $heads->pluck('current_revision_id'))->get();
        $states = (new ReviewStates)->of($revisions);
        $canonical = $this->canonical($revisions);
        $reviewers = [];
        foreach (Principal::query()->whereIn('id', array_values(array_filter(array_map(static fn (ReviewState $state): ?string => $state->latest?->reviewer_id, $states))))->get(['id', 'username']) as $reviewer) {
            $reviewers[$reviewer->id] = $reviewer->username;
        }

        $current = [];
        $pending = [];
        foreach ($revisions as $revision) {
            $payload = $revision->typed();
            $state = $states[$revision->record_id] ?? null;
            $head = $heads->get($revision->record_id);
            $about = EntityState::of($payload);
            $subject = $payload->subject?->id;
            if ($state === null || $head === null || $about === null || $subject === null) {
                continue;
            }
            $entityId = $canonical[$subject] ?? $subject;
            $reading = new StateReading(
                $head->id, $head->reference, $head->incident->reference, $about->value, $state->disposition, $state->status, $revision->id,
                $revision->recorded_at, $revision->author->username, $state->latest?->recorded_at,
                $state->latest === null ? null : ($reviewers[$state->latest->reviewer_id] ?? null),
            );
            if ($state->disposition === Disposition::Accepted && $state->status === ReviewStatus::Reviewed) {
                $best = $current[$entityId][$about->dimension->value] ?? null;
                if ($best === null || [$reading->reviewedAt, $reading->reference] > [$best->reviewedAt, $best->reference]) {
                    $current[$entityId][$about->dimension->value] = $reading;
                }
            } elseif ($state->needsReview() && in_array($state->disposition, [Disposition::Proposed, Disposition::Accepted], true)) {
                $pending[$entityId][$about->dimension->value][] = $reading;
            }
        }
        foreach ($pending as $entityId => $byDimension) {
            foreach ($byDimension as $dimension => $readings) {
                usort($readings, static fn (StateReading $a, StateReading $b): int => $b->recordedAt <=> $a->recordedAt ?: strcmp($b->reference, $a->reference));
                $pending[$entityId][$dimension] = $readings;
            }
        }

        return new EstateReadings($current, $pending);
    }

    /**
     * @param  iterable<AssertionRevision>  $revisions
     * @return array<string, string> the Entity a merged subject was merged into, by merged Entity id
     */
    private function canonical(iterable $revisions): array
    {
        $subjects = [];
        foreach ($revisions as $revision) {
            $subject = $revision->typed()->subject?->id;
            if ($subject !== null) {
                $subjects[$subject] = true;
            }
        }
        $merged = [];
        foreach (Entity::query()->whereIn('id', array_keys($subjects))->whereNotNull('merged_into')->get(['id', 'merged_into']) as $entity) {
            $merged[$entity->id] = (string) $entity->merged_into;
        }

        return $merged;
    }
}
