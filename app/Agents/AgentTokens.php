<?php

declare(strict_types=1);

namespace App\Agents;

use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\StaleRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use Laravel\Passport\PersonalAccessTokenResult;

final class AgentTokens
{
    /**
     * Issues a Passport token for the named Agent, creating the Agent identity on first use. The
     * plain token is returned once and never stored.
     *
     * @return array{0: AgentToken, 1: string}
     */
    public function issue(Incident $incident, Principal $issuer, string $agent, CarbonImmutable $expiresAt): array
    {
        return DB::transaction(function () use ($incident, $issuer, $agent, $expiresAt): array {
            $principal = $this->agentNamed($agent);
            $result = $this->mint($principal, $expiresAt);

            $token = AgentToken::query()->create([
                'incident_id' => $incident->id,
                'principal_id' => $principal->id,
                'issued_by' => $issuer->id,
                'author_id' => $issuer->id,
                'passport_token_id' => $result->accessTokenId,
                'expires_at' => $expiresAt,
                'use_count' => 0,
            ]);

            return [$token, $result->accessToken];
        });
    }

    /** @throws StaleRecord */
    public function revoke(AgentToken $token, int $version, Principal $by): AgentToken
    {
        return DB::transaction(function () use ($token, $version, $by): AgentToken {
            $stored = AgentToken::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            if ($stored->revoked_at !== null) {
                return $stored;
            }
            $stored = $stored->change($version, ['revoked_at' => Date::now()], $by);
            $this->revokePassport($stored->passport_token_id);

            return $stored;
        });
    }

    /**
     * Tokens outlive nothing that justified them: once the issuer is below Analyst in the Incident
     * (demoted or removed) their active tokens there are revoked, audited as `$by`'s doing.
     */
    public function revokeIfIssuerLostAccess(Incident $incident, Principal $issuer, Principal $by): void
    {
        $role = IncidentAccess::roleOf($issuer, $incident);
        if ($role?->atLeast(Role::Analyst) === true) {
            return;
        }

        $this->revokeActive(AgentToken::query()->where('incident_id', $incident->id)->where('issued_by', $issuer->id), $by);
    }

    /** The issuer is disabled or refused by the identity provider: nothing they issued may keep working. */
    public function revokeAllIssuedBy(Principal $issuer): void
    {
        $this->revokeActive(AgentToken::query()->where('issued_by', $issuer->id), $issuer);
    }

    /** An Agent logging itself out (`DELETE /api/token`) must not leave its row looking active. */
    public function markRevokedByPassportToken(string $passportTokenId, Principal $by): void
    {
        $token = AgentToken::query()->where('passport_token_id', $passportTokenId)->first();
        if ($token !== null) {
            $this->revoke($token, $token->version, $by);
        }
    }

    /** @param  Builder<AgentToken>  $query */
    private function revokeActive(Builder $query, Principal $by): void
    {
        foreach ($query->whereNull('revoked_at')->get() as $token) {
            $this->revoke($token, $token->version, $by);
        }
    }

    private function agentNamed(string $username): Principal
    {
        $principal = Principal::query()->firstOrCreate(
            ['username' => $username],
            ['kind' => PrincipalKind::Agent, 'display_name' => $username, 'is_admin' => false],
        );
        if ($principal->kind !== PrincipalKind::Agent) {
            throw ValidationException::withMessages(['agent' => "{$username} belongs to a person"]);
        }

        return $principal;
    }

    /** @return PersonalAccessTokenResult<string> */
    private function mint(Principal $principal, CarbonImmutable $expiresAt): PersonalAccessTokenResult
    {
        // Passport reads the lifetime from a static when it builds the grant; restore it for Octane workers.
        $previous = Passport::$personalAccessTokensExpireIn;
        Passport::personalAccessTokensExpireIn(Date::now()->diff($expiresAt));
        try {
            return $principal->createToken($principal->username);
        } finally {
            Passport::$personalAccessTokensExpireIn = $previous;
        }
    }

    private function revokePassport(string $passportTokenId): void
    {
        Passport::refreshToken()->newQuery()->where('access_token_id', $passportTokenId)->update(['revoked' => true]);
        Passport::token()->newQuery()->whereKey($passportTokenId)->update(['revoked' => true]);
    }
}
