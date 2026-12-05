<?php

declare(strict_types=1);

namespace App\Actions;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Nvd\NvdVulnerabilities;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\Codes;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceItems;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording Courses of Action, their targets and Citations (ADR 0032). */
final class CourseOfActions
{
    public function __construct(private readonly Citations $citations, private readonly ReferenceItems $items, private readonly NvdVulnerabilities $nvd) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): CourseOfAction
    {
        return CourseOfAction::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Course of Action not found');
    }

    /** @throws ValidationException */
    public function record(Incident $incident, NewCourseOfAction $new, Principal $author): CourseOfAction
    {
        $this->ensureCves($new->targets, $author);

        return DB::transaction(function () use ($incident, $new, $author): CourseOfAction {
            $settled = $this->settle(null, $new->status, $new->doneAt, null, $author);
            $action = CourseOfAction::query()->create([
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'CA', 'course_of_actions'),
                'name' => $new->name,
                'description' => $new->description,
                'status' => $new->status,
                'owner_id' => $this->owner($incident, $new->owner),
                'due' => $new->due,
                'done_at' => $settled['done_at'],
                'review_state' => $settled['review_state'] ?? ReviewState::initialFor($author),
                'confidence' => $new->confidence,
                'author_id' => $author->id,
            ]);
            $this->syncTargets($incident, $action, $new->targets, $author);
            foreach ($new->citations as $i => $citation) {
                $this->citations->add($incident, ClaimType::CourseOfAction, $action->id, $citation, $author, "citations.{$i}.evidence");
            }

            return $action;
        });
    }

    /**
     * An Agent moving an action to `done` sets it back to `proposed` (ADR 0003); a status change by a person leaves the Review State alone.
     *
     * @param  array<string, mixed>  $columns  name, description, status, due, done_at, confidence, owner (username or null)
     * @param  list<NewActionTarget>|null  $targets  replaces the targets when given
     *
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function edit(CourseOfAction $action, int $version, array $columns, ?array $targets, Principal $author): CourseOfAction
    {
        $incident = Incident::query()->findOrFail($action->incident_id);
        $this->ensureCves($targets ?? [], $author);

        return DB::transaction(function () use ($incident, $action, $version, $columns, $targets, $author): CourseOfAction {
            $stored = CourseOfAction::query()->whereKey($action->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            if (array_key_exists('owner', $columns)) {
                $owner = $columns['owner'];
                $columns['owner_id'] = $this->owner($incident, is_string($owner) ? $owner : null);
                unset($columns['owner']);
            }
            $status = $columns['status'] ?? $stored->status;
            assert($status instanceof ActionStatus);
            $given = $columns['done_at'] ?? null;
            assert($given === null || $given instanceof CarbonImmutable);
            $settled = $this->settle($stored->status, $status, $given, $stored->done_at, $author);
            $columns['done_at'] = $settled['done_at'];
            if (isset($settled['review_state'])) {
                $columns['review_state'] = $settled['review_state'];
            }
            if ($targets !== null && $this->syncTargets($incident, $stored, $targets, $author)) {
                $columns['link_revision'] = $stored->link_revision + 1;
            }

            return $stored->change($version, $columns, $author);
        });
    }

    /**
     * Removes the action with its targets and Citations; they stay in the audit log. Refused while a Finding cites it.
     *
     * @throws StaleRecord
     * @throws CodedConflict
     */
    public function delete(CourseOfAction $action, int $version, Principal $author): void
    {
        DB::transaction(function () use ($action, $version, $author): void {
            $action->tombstone($version, $author);

            $citing = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::CourseOfAction)->where('target_id', $action->id)->get()
                ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->values()->all();
            if ($citing !== []) {
                throw new CodedConflict('Cited by '.implode(', ', $citing).'; remove those Citations first.', array_values($citing));
            }
            $owned = [
                ...CourseOfActionTarget::query()->where('course_of_action_id', $action->id)->get()->all(),
                ...Citation::query()->on(ClaimType::CourseOfAction, $action->id)->get()->all(),
            ];
            array_map(static fn (Record $r): Record => $r->tombstone($r->version, $author), $owned);
        });
    }

    /** @throws ValidationException */
    public function cite(Incident $incident, CourseOfAction $action, NewCitation $cite, Principal $author): Citation
    {
        return $this->citations->add($incident, ClaimType::CourseOfAction, $action->id, $cite, $author);
    }

    /**
     * `done_at` is set when the status becomes `done` (a given past time wins) and cleared when it leaves `done`.
     *
     * @return array{done_at: CarbonImmutable|null, review_state?: ReviewState}
     *
     * @throws ValidationException
     */
    private function settle(?ActionStatus $was, ActionStatus $now, ?CarbonImmutable $given, ?CarbonImmutable $current, Principal $author): array
    {
        if ($now !== ActionStatus::Done) {
            if ($given !== null) {
                throw ValidationException::withMessages(['done_at' => ['Only a done action has a done_at time.']]);
            }

            return ['done_at' => null];
        }
        if ($given !== null && $given->isFuture()) {
            throw ValidationException::withMessages(['done_at' => ['done_at must not be in the future.']]);
        }
        $settled = ['done_at' => $given ?? ($was === ActionStatus::Done ? $current : null) ?? CarbonImmutable::instance(Date::now())];
        if ($was !== ActionStatus::Done && $author->kind === PrincipalKind::Agent) {
            $settled['review_state'] = ReviewState::Proposed;
        }

        return $settled;
    }

    /** @throws ValidationException */
    private function owner(Incident $incident, ?string $username): ?string
    {
        if ($username === null) {
            return null;
        }
        $person = Principal::query()->where('username', $username)->where('kind', PrincipalKind::Human)->first();
        if ($person === null || ! IncidentMember::query()->where('incident_id', $incident->id)->where('principal_id', $person->id)->exists()) {
            throw ValidationException::withMessages(['owner' => ["{$username} is not a person who is a member of this Incident."]]);
        }

        return $person->id;
    }

    /**
     * A target naming a CVE becomes a Vulnerability item first (ADR 0035), outside the transaction.
     *
     * @param  list<NewActionTarget>  $targets
     *
     * @throws ValidationException
     */
    private function ensureCves(array $targets, Principal $author): void
    {
        foreach ($targets as $i => $target) {
            $this->nvd->ensureIfCve($target->code, $author, "targets.{$i}.code");
        }
    }

    /**
     * Makes the live targets equal `$wanted`: ones dropped are tombstoned, new ones created.
     *
     * @param  list<NewActionTarget>  $wanted
     * @return bool whether any target was added or dropped
     *
     * @throws ValidationException
     */
    private function syncTargets(Incident $incident, CourseOfAction $action, array $wanted, Principal $author): bool
    {
        $resolved = [];
        foreach ($wanted as $i => $target) {
            [$column, $id] = $this->resolve($incident, $target, "targets.{$i}.code");
            $resolved["{$target->relation->value}:{$column}:{$id}"] = [$target->relation, $column, $id];
        }
        $live = CourseOfActionTarget::query()->where('course_of_action_id', $action->id)->get();
        $have = [];
        $changed = false;
        foreach ($live as $row) {
            $column = $row->observation_id !== null ? 'observation_id' : 'reference_id';
            $key = "{$row->relation->value}:{$column}:".($row->observation_id ?? $row->reference_id);
            if (isset($resolved[$key])) {
                $have[$key] = true;

                continue;
            }
            $row->tombstone($row->version, $author);
            $changed = true;
        }
        foreach ($resolved as $key => [$relation, $column, $id]) {
            if (isset($have[$key])) {
                continue;
            }
            CourseOfActionTarget::query()->create([
                'incident_id' => $incident->id,
                'course_of_action_id' => $action->id,
                'relation' => $relation,
                $column => $id,
                'author_id' => $author->id,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @return array{string, string} the column to fill and the id: an Observation of the Incident, else a Reference Data item
     *
     * @throws ValidationException
     */
    private function resolve(Incident $incident, NewActionTarget $target, string $field): array
    {
        $fail = static fn (string $message): ValidationException => ValidationException::withMessages([$field => [$message]]);
        $prefixes = array_map(static fn (Kind $k): string => $k->prefix(), Kind::cases());
        $isObservation = preg_match('/^([A-Z]{2})-\d+$/', $target->code, $m) === 1 && in_array($m[1], $prefixes, true);

        if ($isObservation) {
            $observation = Observation::query()->live()->where('incident_id', $incident->id)->where('code', $target->code)->first()
                ?? throw $fail("{$target->code} is not an Observation in this Incident.");
            if (! in_array($observation->kind, $target->relation->observationKinds(), true)) {
                throw $fail("A Course of Action cannot {$target->relation->value} {$target->code} ({$observation->kind->value}).");
            }

            return ['observation_id', $observation->id];
        }

        try {
            $item = $this->items->find($target->code);
        } catch (NotFoundHttpException) {
            throw $fail("{$target->code} is not in Reference Data.");
        }
        if (! in_array($item->kind, $target->relation->referenceKinds(), true)) {
            throw $fail("A Course of Action cannot {$target->relation->value} {$target->code} ({$item->kind->value}).");
        }

        return ['reference_id', $item->id];
    }
}
