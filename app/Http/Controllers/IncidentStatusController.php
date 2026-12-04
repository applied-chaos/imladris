<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\StaleIncident;
use App\Http\Requests\ChangeStatusRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentPresenter;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Incidents\StatusChanges;
use App\Records\StaleRecord;
use App\Retention\RetentionYears;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class IncidentStatusController extends Controller
{
    public function __construct(private readonly StatusChanges $changes, private readonly IncidentPresenter $presenter) {}

    /**
     * Move the Incident to another status (Lead, a person). Each change is recorded as an Event on the Timeline. `closed` makes the Incident read-only and starts its Retention Period (`retention_years` 1, 2, 3 or 5, else the system default); a Lead reopens it by moving it to any other status, which ends the period. Send the `version` you read.
     */
    #[Response(200, 'The updated Incident', type: 'IncidentData')]
    #[Response(409, 'Stale version; the body carries the current Incident', type: 'StaleIncident')]
    public function update(ChangeStatusRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Lead);
        $status = $request->enum('status', IncidentStatus::class);
        assert($status instanceof IncidentStatus);
        $reason = $request->input('reason');
        $years = $request->enum('retention_years', RetentionYears::class);

        try {
            $incident = $this->changes->change($access->incident, $request->integer('version'), $status, is_string($reason) ? trim($reason) : '', $principal, $years);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Incident);

            return response()->json(new StaleIncident($stale->getMessage(), $this->presenter->one($current, $access->role)), 409);
        }

        return response()->json($this->presenter->one($incident, $access->role));
    }
}
