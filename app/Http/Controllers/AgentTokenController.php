<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\AgentToken;
use App\Agents\AgentTokens;
use App\Data\AgentTokenData;
use App\Data\AgentTokenIssued;
use App\Data\StaleAgentToken;
use App\Http\Access\RequiresRole;
use App\Http\Requests\IssueAgentTokenRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AgentTokenController extends Controller
{
    public function __construct(private readonly AgentTokens $tokens) {}

    /**
     * An Incident's Agent tokens, newest first, including revoked and expired ones (Analyst or Lead).
     *
     * @return list<AgentTokenData>
     */
    #[Response(200, 'The tokens', type: 'list<AgentTokenData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Analyst);

        return array_values(AgentToken::query()->where('incident_id', $access->incident->id)
            ->with(['agent', 'issuer'])->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(static fn (AgentToken $t): AgentTokenData => AgentTokenData::fromToken($t))
            ->all());
    }

    /**
     * Issue a token that lets an Agent act in this Incident until `expires_at` (at most 90 days). The token is shown once.
     */
    #[Response(201, 'The token record and the plain token', type: 'AgentTokenIssued')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function store(IssueAgentTokenRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

        [$token, $plain] = $this->tokens->issue(
            $access->incident,
            $principal,
            $request->string('agent')->toString(),
            CarbonImmutable::parse($request->string('expires_at')->toString()),
        );

        return response()->json(AgentTokenIssued::fromIssued($token->load(['agent', 'issuer']), $plain), 201);
    }

    /**
     * Revoke a token (Analyst or Lead). Send `?version=` of the token; revoking a revoked token succeeds.
     */
    #[Response(204, 'Revoked')]
    #[Response(409, 'Stale version; the body carries the current token', type: StaleAgentToken::class)]
    #[RequiresRole(Role::Analyst, human: true)]
    public function destroy(VersionRequest $request, string $code, string $id): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $token = AgentToken::query()->where('incident_id', $access->incident->id)->findOrFail($id);

        $this->tokens->revoke($token, $request->integer('version'), $principal);

        return response()->json(null, 204);
    }
}
