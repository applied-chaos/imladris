<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agents\AgentRun;
use App\Agents\CurrentRun;
use App\Agents\RunClosure;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Incidents\Incident;
use App\Models\Principal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `run.open`: every Agent write names an open Agent Run in the `Agent-Run` header. A Run that has been idle too long
 * counts as closed even if the sweep has not reached it yet, and a Run opened for an Incident writes only there and in its sub-incidents. The Run is exposed to the rest of the request as `CurrentRun`.
 */
final class RequireOpenRun
{
    public const string HEADER = 'Agent-Run';

    public function __construct(private readonly CurrentRun $current) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();
        if (! $principal instanceof Principal || ! $principal->isAgent() || $request->isMethodSafe()) {
            return $next($request);
        }

        $id = $request->header(self::HEADER);
        if (! is_string($id) || $id === '') {
            throw new ApiException(422, 'run.required', 'Name an open Agent Run in the Agent-Run header: open one with POST /api/v1/agent-runs.', [self::HEADER => ['The Agent-Run header is required.']]);
        }

        $run = Str::isUuid($id) ? AgentRun::query()->where('agent_id', $principal->id)->find($id) : null;
        if ($run === null) {
            throw new ApiException(422, 'run.unknown', 'That Agent Run does not exist for this Agent.', [self::HEADER => ['No such Agent Run.']]);
        }
        if ($run->isOpen() && $run->last_activity_at->addHours(AgentRun::IDLE_HOURS)->isBefore(Date::now())) {
            $run->close(RunClosure::Idle);
        }
        if (! $run->isOpen()) {
            throw new ApiException(409, 'run.closed', 'That Agent Run is closed; open a new one.');
        }
        $incident = $request->attributes->get(RequiresCapability::REQUEST_KEY);
        if ($run->incident_id !== null && $incident instanceof Incident && ! in_array($run->incident_id, $incident->lineageIds(), true)) {
            throw new ApiException(409, 'run.other_incident', 'That Agent Run was opened for another Incident; open one for this Incident, or one for no Incident.');
        }

        $run->touchActivity();
        $this->current->run = $run;

        return $next($request);
    }
}
