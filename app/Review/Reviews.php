<?php

declare(strict_types=1);

namespace App\Review;

use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraphLoader;
use App\Findings\Support\SupportState;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use App\Records\Record;
use App\Records\ReviewState;
use App\Timeline\Event;
use App\Timeline\EventKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Reads an Incident's claims and records accept and reject decisions (ADR 0003). Callers check the reviewer is a person. */
final class Reviews
{
    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter) {}

    /**
     * Live claims of the Incident, optionally of one kind; merged-away Observations and tombstones are not claims.
     *
     * @return list<Claim>
     */
    public function claims(Incident $incident, ?ReviewKind $only = null, bool $lock = false): array
    {
        $claims = [];
        foreach ($only === null ? ReviewKind::cases() : [$only] as $kind) {
            $query = $kind->model()::query()->with('author')->where('incident_id', $incident->id)->orderBy('code');
            if ($kind === ReviewKind::Observation) {
                $query->whereNull('merged_into_id');
            }
            if ($kind === ReviewKind::Event) {
                $query->where('kind', '!=', EventKind::IncidentStatus->value);
            }
            if ($lock) {
                $query->lockForUpdate();
            }
            foreach ($query->get() as $record) {
                $claims[] = Claim::of($kind, $record);
            }
        }

        return $claims;
    }

    /** Claims in Review State `proposed`, as the queue counts them. */
    public function proposedCount(Incident $incident): int
    {
        return count(array_filter($this->claims($incident), static fn (Claim $claim): bool => $claim->state === ReviewState::Proposed));
    }

    public function find(Incident $incident, string $code): Claim
    {
        $kind = ReviewKind::forCode($code);
        /** @var Builder<Record>|null $query */
        $query = $kind?->model()::query()->with('author')->where('incident_id', $incident->id)->where('code', $code);
        $record = $query?->first();
        if ($record instanceof Event && $record->isStatusChange()) {
            $record = null;
        }

        return $kind === null || $record === null || ($record instanceof Observation && $record->merged_into_id !== null)
            ? throw new NotFoundHttpException('Claim not found')
            : Claim::of($kind, $record);
    }

    /**
     * Accepts every code, or none: an unsupported claim refuses the lot. Claims already accepted are left alone.
     *
     * @param  list<string>  $codes
     * @return list<Claim>
     */
    public function accept(Incident $incident, Principal $reviewer, array $codes, string $reason): array
    {
        return $this->decide($incident, $reviewer, $codes, ReviewState::Accepted, $reason);
    }

    /** @return list<Claim> */
    public function reject(Incident $incident, Principal $reviewer, string $code, string $reason): array
    {
        return $this->decide($incident, $reviewer, [$code], ReviewState::Rejected, $reason);
    }

    /**
     * @param  list<string>  $codes
     * @return list<Claim>
     */
    private function decide(Incident $incident, Principal $reviewer, array $codes, ReviewState $state, string $reason): array
    {
        $codes = array_values(array_unique($codes));
        sort($codes);

        return DB::transaction(function () use ($incident, $reviewer, $codes, $state, $reason): array {
            $wanted = array_map(fn (string $code): Claim => $this->find($incident, $code), $codes);
            $claims = [];
            foreach ($wanted as $claim) {
                $claims[] = $this->locked($claim);
            }
            $pending = array_values(array_filter($claims, static fn (Claim $c): bool => $c->state !== $state));
            if ($state === ReviewState::Accepted) {
                $this->requireSupported($incident, $pending);
            }
            foreach ($pending as $claim) {
                $claim->record->changeAs($reviewer, $claim->record->version, ['review_state' => $state]);
                ClaimReview::query()->create([
                    'incident_id' => $incident->id,
                    'claim_type' => $claim->kind,
                    'claim_id' => $claim->record->id,
                    'state' => $state,
                    'reason' => $reason,
                    'author_id' => $reviewer->id,
                ]);
            }

            return array_map(fn (Claim $c): Claim => $this->find($incident, $c->code), $claims);
        });
    }

    private function locked(Claim $claim): Claim
    {
        $record = $claim->kind->model()::query()->with('author')->whereKey($claim->record->id)->lockForUpdate()->firstOrFail();

        return Claim::of($claim->kind, $record);
    }

    /** @param list<Claim> $claims */
    private function requireSupported(Incident $incident, array $claims): void
    {
        $needing = array_filter($claims, static fn (Claim $c): bool => $c->kind->needsSupport());
        if ($needing === []) {
            return;
        }
        $graph = $this->loader->load($incident, []);
        $weak = array_values(array_map(
            static fn (Claim $c): string => $c->code,
            array_filter($needing, fn (Claim $c): bool => $this->supporter->evaluate($graph, $c->node())->state !== SupportState::Supported),
        ));
        if ($weak !== []) {
            throw new ConflictHttpException(implode(', ', $weak).' not Supported. Add a Citation or leave them out.');
        }
    }
}
