<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\AgentRun;
use App\Agents\RunClosure;
use App\Data\AgentRunData;
use App\Data\AgentRunPage;
use App\Http\Access\RequiresKind;
use App\Http\Api\CursorPage;
use App\Http\Requests\OpenRunRequest;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class AgentRunController extends Controller
{
    /**
     * Your Agent Runs (an Agent), or every Agent's (an Administrator), newest first.
     */
    #[Response(200, 'A page of Agent Runs', type: 'AgentRunPage')]
    #[Response(403, 'Only Agents and Administrators')]
    public function index(Request $request): AgentRunPage
    {
        $page = CursorPage::of(
            $this->visible($this->principal($request))->with(['agent', 'incident'])->orderByDesc('opened_at')->orderByDesc('id'),
            $request,
            static fn (AgentRun $run): AgentRunData => AgentRunData::fromRun($run),
        );

        return new AgentRunPage($page['data'], $page['next_cursor']);
    }

    /**
     * One Agent Run.
     */
    #[Response(200, 'The Run', type: 'AgentRunData')]
    #[Response(403, 'Only Agents and Administrators')]
    public function show(Request $request, string $run): AgentRunData
    {
        return AgentRunData::fromRun($this->find($request, $run));
    }

    /**
     * Open a Run before writing: say which model and tools you use and why. Name `incident` (UUID or reference) when the
     * work is for one Incident, which needs `run.record` on it. Send the returned `id` as `Agent-Run` on every write.
     */
    #[Response(201, 'The open Run', type: 'AgentRunData')]
    #[Response(403, 'Only Agents; or no run.record on that Incident')]
    #[RequiresKind(PrincipalKind::Agent)]
    public function store(OpenRunRequest $request): JsonResponse
    {
        $agent = $this->principal($request);
        $incident = null;
        if ($request->incident() !== null) {
            $incident = Incident::findByIdOrReference($request->incident());
            if ($incident === null || ! Standing::of($agent)->can(Capability::RunRecord, $incident)) {
                throw new AccessDeniedHttpException('Requires run.record on that Incident');
            }
        }

        $now = Date::now();
        $run = AgentRun::query()->create([
            'agent_id' => $agent->id,
            'incident_id' => $incident?->id,
            'model' => trim($request->string('model')->toString()),
            'tools' => $request->tools(),
            'purpose' => trim($request->string('purpose')->toString()),
            'opened_at' => $now,
            'last_activity_at' => $now,
        ]);

        return response()->json(AgentRunData::fromRun($run->load(['agent', 'incident'])), 201);
    }

    /**
     * Close your own Run. Closing a closed Run succeeds and keeps how it first ended.
     */
    #[Response(200, 'The closed Run', type: 'AgentRunData')]
    #[Response(403, 'Only Agents')]
    #[RequiresKind(PrincipalKind::Agent)]
    public function close(Request $request, string $run): JsonResponse
    {
        $held = $this->find($request, $run);
        $held->close(RunClosure::Explicit);

        return response()->json(AgentRunData::fromRun($held->load(['agent', 'incident'])));
    }

    private function find(Request $request, string $id): AgentRun
    {
        return $this->visible($this->principal($request))->with(['agent', 'incident'])->findOrFail($id);
    }

    /** @return Builder<AgentRun> */
    private function visible(Principal $principal): Builder
    {
        return match (true) {
            $principal->isAgent() => AgentRun::query()->where('agent_id', $principal->id),
            $principal->is_admin => AgentRun::query(),
            default => throw new AccessDeniedHttpException('Only Agents and Administrators see Agent Runs'),
        };
    }
}
