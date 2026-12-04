<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ClosedIncidentData;
use App\Data\PurgePreviewData;
use App\Data\StaleRetention;
use App\Data\PurgeRequestedData;
use App\Data\RetentionOverviewData;
use App\Data\TombstoneData;
use App\Http\Requests\ChangeRetentionRequest;
use App\Http\Requests\DefaultRetentionRequest;
use App\Http\Requests\PurgeRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentStatus;
use App\Jobs\PurgeIncident;
use App\Models\Principal;
use App\Retention\IncidentTombstone;
use App\Retention\Purges;
use App\Retention\PurgeState;
use App\Retention\RetentionPeriod;
use App\Retention\RetentionPeriods;
use App\Retention\RetentionYears;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Admin retention console (ADR 0010). It lives outside `/incidents/{code}`, so the closed-Incident write block never
 * applies and an Admin still gets no access to an Incident's contents: everything here is metadata.
 */
final class RetentionController extends Controller
{
    public function __construct(private readonly RetentionPeriods $periods, private readonly Purges $purges) {}

    /**
     * Closed Incidents with their Retention Periods and Purge state, and the tombstones of purged ones (Admin). Metadata only.
     */
    #[Response(200, 'The retention overview', type: 'RetentionOverviewData')]
    public function index(Request $request): RetentionOverviewData
    {
        $this->admin($request);

        return $this->overview();
    }

    /**
     * Set the default Retention Period for Incidents closed from now on (Admin).
     */
    #[Response(200, 'The retention overview', type: 'RetentionOverviewData')]
    public function setDefault(DefaultRetentionRequest $request): RetentionOverviewData
    {
        $admin = $this->admin($request);
        $years = $request->enum('years', RetentionYears::class);
        assert($years instanceof RetentionYears);
        $this->periods->setDefault($years, $admin);

        return $this->overview();
    }

    /**
     * Change one closed Incident's Retention Period (Admin). Send the period's `version` from the overview; the expiry is recalculated from the closing date.
     */
    #[Response(200, 'The retention overview', type: 'RetentionOverviewData')]
    #[Response(409, 'Stale version; the body carries the current period', type: 'StaleRetention')]
    public function change(ChangeRetentionRequest $request, string $code): RetentionOverviewData|JsonResponse
    {
        $admin = $this->admin($request);
        $period = $this->periods->live($this->closedIncident($code)) ?? throw new NotFoundHttpException('No closed Incident has that code.');
        $years = $request->enum('years', RetentionYears::class);
        assert($years instanceof RetentionYears);

        try {
            $this->periods->change($period, $request->integer('version'), $years, $admin);
        } catch (StaleRecord $stale) {
            $row = collect($this->overview()->closed)->firstWhere('code', $code);
            assert($row instanceof ClosedIncidentData);

            return response()->json(new StaleRetention($stale->getMessage(), $row), 409);
        }

        return $this->overview();
    }

    /**
     * What a Purge of this closed Incident would remove and keep (Admin).
     */
    #[Response(200, 'The preview', type: 'PurgePreviewData')]
    public function preview(Request $request, string $code): PurgePreviewData
    {
        $this->admin($request);
        $incident = $this->closedIncident($code);
        $period = $this->periods->live($incident) ?? throw new NotFoundHttpException('No closed Incident has that code.');

        return $this->purges->preview($incident, $period);
    }

    /**
     * Approve the Purge of an expired closed Incident (Admin). `confirm` must be the Incident code, typed exactly. It runs as a job that deletes the Incident's rows, audit history and stored Evidence and leaves a tombstone: follow it with `GET /api/admin/retention/tombstones/{code}` until `bytes_removed` is true. Repeating the request for a purged Incident finishes any byte removal still pending.
     */
    #[Response(202, 'The Purge is queued', type: 'PurgeRequestedData')]
    #[Response(409, 'The Incident is not closed with an expired Retention Period')]
    public function purge(PurgeRequest $request, string $code): JsonResponse
    {
        $admin = $this->admin($request);
        if ($request->string('confirm')->toString() !== $code) {
            throw ValidationException::withMessages(['confirm' => ["Type {$code} to confirm."]]);
        }
        if (! IncidentTombstone::query()->where('code', $code)->exists()) {
            $this->purges->eligibility($this->closedIncident($code));
        }
        PurgeIncident::dispatch($code, $admin->id);

        return response()->json(new PurgeRequestedData($code), 202);
    }

    /**
     * What a Purge left behind, and whether the stored bytes are gone yet (Admin).
     */
    #[Response(200, 'The tombstone', type: 'TombstoneData')]
    public function tombstone(Request $request, string $code): TombstoneData
    {
        $this->admin($request);

        return TombstoneData::of(IncidentTombstone::query()->with(['purger', 'retentionSetter'])->where('code', $code)->firstOrFail());
    }

    private function admin(Request $request): Principal
    {
        $principal = $this->principal($request);
        if (! $principal->is_admin) {
            throw new AccessDeniedHttpException('Requires an Admin');
        }

        return $principal;
    }

    private function closedIncident(string $code): Incident
    {
        $incident = Incident::query()->where('code', $code)->first();
        if ($incident === null || $incident->status !== IncidentStatus::Closed) {
            throw new NotFoundHttpException('No closed Incident has that code.');
        }

        return $incident;
    }

    private function overview(): RetentionOverviewData
    {
        $now = now();
        $closed = [];
        $live = RetentionPeriod::query()->with('author')->get();
        $incidents = Incident::query()->whereIn('id', $live->pluck('incident_id'))->where('status', IncidentStatus::Closed)->get()->keyBy('id');
        foreach ($live as $period) {
            $incident = $incidents->get($period->incident_id);
            if ($incident !== null) {
                $closed[] = new ClosedIncidentData($incident->code, $incident->title, $period->closed_at->toIso8601ZuluString(), $period->author->username, $period->years, $period->expires_at->toIso8601ZuluString(), $period->expires_at <= $now ? PurgeState::Eligible : PurgeState::NotYet, $period->version);
            }
        }
        $tombstones = IncidentTombstone::query()->with(['purger', 'retentionSetter'])->orderByDesc('purged_at')->get();
        foreach ($tombstones as $t) {
            $closed[] = new ClosedIncidentData($t->code, $t->title, $t->closed_at->toIso8601ZuluString(), $t->retentionSetter->username, $t->retention_years, $t->expires_at->toIso8601ZuluString(), PurgeState::Purged, null);
        }
        usort($closed, static fn (ClosedIncidentData $a, ClosedIncidentData $b): int => strcmp($b->code, $a->code));

        return new RetentionOverviewData(
            $this->periods->defaultYears()->value,
            RetentionYears::offered(),
            $closed,
            array_values($tombstones->map(TombstoneData::of(...))->all()),
        );
    }
}
