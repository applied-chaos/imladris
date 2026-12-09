<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\AgentRun;
use App\Agents\AgentTokens;
use App\Data\AgentData;
use App\Data\AgentPage;
use App\Data\AgentTokenData;
use App\Data\AgentTokenPage;
use App\Data\IssuedAgentToken;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Http\Requests\CreateAgentRequest;
use App\Http\Requests\IssueAgentTokenRequest;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Date;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

final class AgentController extends Controller
{
    public function __construct(private readonly AgentTokens $tokens) {}

    /**
     * Every Agent, oldest first, with how many tokens are live and how many Runs are open (Administrator only).
     */
    #[Response(200, 'A page of Agents', type: 'AgentPage')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function index(Request $request): AgentPage
    {
        $page = CursorPage::of(
            Principal::query()->where('kind', PrincipalKind::Agent->value)->orderBy('created_at')->orderBy('id'),
            $request,
            fn (Principal $agent): AgentData => $this->data($agent),
        );

        return new AgentPage($page['data'], $page['next_cursor']);
    }

    /**
     * Create an Agent (Administrator only). It has no access until someone grants it a Role on an Incident, and no
     * way in until a token is issued. It never signs in through a browser.
     */
    #[Response(201, 'The Agent', type: 'AgentData')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function store(CreateAgentRequest $request): JsonResponse
    {
        $agent = Principal::query()->create([
            'kind' => PrincipalKind::Agent,
            'username' => $request->username(),
            'display_name' => $request->displayName(),
            'is_admin' => false,
        ]);

        return response()->json($this->data($agent->refresh()), 201);
    }

    /**
     * The Agent's tokens, oldest first, revoked ones included. Secrets are never listed.
     */
    #[Response(200, 'A page of tokens', type: 'AgentTokenPage')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function tokens(Request $request, string $agent): AgentTokenPage
    {
        $page = CursorPage::of(
            Passport::token()->newQuery()->where('user_id', $this->agent($agent)->id)->orderBy('created_at')->orderBy('id'),
            $request,
            static fn (Token $token): AgentTokenData => AgentTokenData::fromToken($token),
        );

        return new AgentTokenPage($page['data'], $page['next_cursor']);
    }

    /**
     * Issue a token with `agent:read` (reads) or `agent:write` (reads and writes). The secret is in this response only.
     */
    #[Response(201, 'The token and its secret', type: 'IssuedAgentToken')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function issue(IssueAgentTokenRequest $request, string $agent): JsonResponse
    {
        $target = $this->agent($agent);
        $issued = $this->tokens->issue($target, $request->name(), $request->scopes());

        return response()->json(new IssuedAgentToken($issued->secret, AgentTokenData::fromToken($issued->token)), 201);
    }

    /**
     * Revoke a token now. Revoking one that is already revoked succeeds.
     */
    #[Response(204, 'Revoked')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function revoke(Request $request, string $agent, string $token): HttpResponse
    {
        $held = Passport::token()->newQuery()->where('user_id', $this->agent($agent)->id)->whereKey($token)->firstOr(static fn () => abort(404));
        $this->tokens->revoke($held);

        return response()->noContent();
    }

    private function agent(string $id): Principal
    {
        return Principal::query()->where('kind', PrincipalKind::Agent->value)->findOrFail($id);
    }

    private function data(Principal $agent): AgentData
    {
        $active = Passport::token()->newQuery()->where('user_id', $agent->id)->where('revoked', false)
            ->where(static fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', Date::now()))->count();
        $open = AgentRun::query()->where('agent_id', $agent->id)->whereNull('closed_at')->count();

        return AgentData::fromAgent($agent, $active, $open);
    }
}
