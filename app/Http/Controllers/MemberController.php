<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\MemberData;
use App\Data\StaleMember;
use App\Http\Requests\AddMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Incidents\Membership;
use App\Incidents\Role;
use App\Records\Pap;
use App\Records\StaleRecord;
use App\Records\Tlp;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MemberController extends Controller
{
    public function __construct(private readonly Membership $membership) {}

    /**
     * An Incident's members.
     *
     * @return list<MemberData>
     */
    #[Response(200, 'The members', type: 'list<MemberData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->members($access->incident);
    }

    /**
     * Add a member (Lead only). Returns the members.
     */
    #[Response(201, 'The members after the change', type: 'list<MemberData>')]
    public function store(AddMemberRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Lead);
        $this->membership->add(
            $access->incident,
            $this->membership->humanNamed($request->string('username')->toString()),
            $principal,
            Role::from($request->string('role')->toString()),
        );

        return response()->json($this->members($access->incident), 201);
    }

    /**
     * Change a member's role or markings (Lead only). Send the member's `version`. Returns the members.
     *
     * @return list<MemberData>|JsonResponse
     */
    #[Response(200, 'The members after the change', type: 'list<MemberData>')]
    #[Response(409, 'Stale version, or the last Lead; a stale body carries the current member', type: 'StaleMember')]
    public function update(UpdateMemberRequest $request, string $code, string $username): array|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Lead);
        $changes = [];
        if ($request->has('role')) {
            $changes['role'] = Role::from($request->string('role')->toString());
        }
        foreach (['tlp' => Tlp::class, 'pap' => Pap::class] as $field => $enum) {
            if ($request->has($field)) {
                $changes[$field] = $request->enum($field, $enum);
            }
        }

        try {
            $this->membership->change($access->incident, $username, $request->integer('version'), $changes, $principal);
        } catch (StaleRecord $stale) {
            return $this->stale($stale);
        }

        return $this->members($access->incident);
    }

    /**
     * Remove a member (Lead only); the membership is kept as a tombstone. Send `?version=` of the member.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version, or the last Lead; a stale body carries the current member', type: 'StaleMember')]
    public function destroy(Request $request, string $code, string $username): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Lead);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);

        try {
            $this->membership->remove($access->incident, $username, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            return $this->stale($stale);
        }

        return response()->json(null, 204);
    }

    /** @return list<MemberData> */
    private function members(Incident $incident): array
    {
        return array_values(IncidentMember::query()->where('incident_id', $incident->id)
            ->with(['principal', 'adder'])->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (IncidentMember $m): MemberData => MemberData::fromMember($m))
            ->all());
    }

    private function stale(StaleRecord $stale): JsonResponse
    {
        $current = $stale->current;
        assert($current instanceof IncidentMember);
        $current->load(['principal', 'adder']);

        return response()->json(new StaleMember($stale->getMessage(), MemberData::fromMember($current)), 409);
    }
}
