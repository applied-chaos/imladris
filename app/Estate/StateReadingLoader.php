<?php

declare(strict_types=1);

namespace App\Estate;

use App\Assertions\Assertion;
use App\Assertions\AssertionPayload;
use App\Assertions\AssertionRevision;
use App\Assertions\AssertionType;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Reviews\Disposition;
use App\Reviews\ReviewState;
use App\Reviews\ReviewStates;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads every State Assertion of one type in some Incidents into `EstateReadings`, the one place that decides what is current and
 * what is pending (ADR 0045): **current** is Disposition accepted and review status reviewed, the latest by Review time winning;
 * **pending** is an unreviewed proposal or an accepted one whose support changed. Disposition and review status come from
 * `ReviewStates`, never recomputed. The queries do not grow with the number of subjects.
 */
final class StateReadingLoader
{
    /**
     * @param  list<Incident>  $incidents
     * @param  Closure(AssertionPayload): (array{string, BackedEnum, StateValue}|null)  $about  the subject id, dimension and value a payload gives
     * @param  Closure(iterable<AssertionRevision>): array<string, string>  $canonical  the subject a merged subject means today, by stored subject id
     */
    public function load(array $incidents, AssertionType $type, Closure $about, Closure $canonical): EstateReadings
    {
        $heads = Assertion::query()->where('type', $type->value)->where('withdrawn', false)
            ->whereIn('incident_id', array_map(static fn (Incident $incident): string => $incident->id, $incidents))
            ->with('incident')->get()->keyBy('id');
        /** @var Collection<int, AssertionRevision> $revisions */
        $revisions = AssertionRevision::query()->with('author')->whereIn('id', $heads->pluck('current_revision_id'))->get();
        $states = (new ReviewStates)->of($revisions);
        $merged = $canonical($revisions);
        $reviewers = [];
        foreach (Principal::query()->whereIn('id', array_values(array_filter(array_map(static fn (ReviewState $state): ?string => $state->latest?->reviewer_id, $states))))->get(['id', 'username']) as $reviewer) {
            $reviewers[$reviewer->id] = $reviewer->username;
        }

        /** @var array<string, array<string, StateReading>> $current */
        $current = [];
        /** @var array<string, array<string, list<StateReading>>> $pending */
        $pending = [];
        foreach ($revisions as $revision) {
            $state = $states[$revision->record_id] ?? null;
            $head = $heads->get($revision->record_id);
            $read = $about($revision->typed());
            if ($state === null || $head === null || $read === null) {
                continue;
            }
            [$subject, $dimension, $value] = $read;
            $dimension = (string) $dimension->value;
            $subjectId = $merged[$subject] ?? $subject;
            $reading = new StateReading(
                $head->id, $head->reference, $head->incident->reference, $value, $state->disposition, $state->status, $revision->id,
                $revision->recorded_at, $revision->author->username, $state->latest?->recorded_at,
                $state->latest === null ? null : ($reviewers[$state->latest->reviewer_id] ?? null),
            );
            // Accepted with support changed since stays current, marked stale: a known compromise must not read unknown.
            if ($state->holds(Disposition::Accepted)) {
                $best = $current[$subjectId][$dimension] ?? null;
                if ($best === null || [$reading->reviewedAt, $reading->reference] > [$best->reviewedAt, $best->reference]) {
                    $current[$subjectId][$dimension] = $reading;
                }
            }
            if ($state->needsReview() && in_array($state->disposition, [Disposition::Proposed, Disposition::Accepted], true)) {
                $pending[$subjectId][$dimension][] = $reading;
            }
        }
        foreach ($pending as $subjectId => $byDimension) {
            foreach ($byDimension as $dimension => $readings) {
                usort($readings, static fn (StateReading $a, StateReading $b): int => $b->recordedAt <=> $a->recordedAt ?: strcmp($b->reference, $a->reference));
                $pending[$subjectId][$dimension] = $readings;
            }
        }

        return new EstateReadings($current, $pending);
    }
}
