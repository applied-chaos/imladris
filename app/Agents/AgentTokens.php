<?php

declare(strict_types=1);

namespace App\Agents;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\StaleRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;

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
            $passportId = $result->accessTokenId;
            assert(is_string($passportId));

            $token = AgentToken::query()->create([
                'incident_id' => $incident->id,
                'principal_id' => $principal->id,
                'issued_by' => $issuer->id,
                'author_id' => $issuer->id,
                'passport_token_id' => $passportId,
                'expires_at' => $expiresAt,
                'use_count' => 0,
            ]);
            $accessToken = $result->accessToken;
            assert(is_string($accessToken));

            return [$token, $accessToken];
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

    /** An Agent logging itself out (`DELETE /api/token`) must not leave its row looking active. */
    public function markRevokedByPassportToken(string $passportTokenId, Principal $by): void
    {
        $token = AgentToken::query()->where('passport_token_id', $passportTokenId)->first();
        if ($token !== null) {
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

    private function mint(Principal $principal, CarbonImmutable $expiresAt): \Laravel\Passport\PersonalAccessTokenResult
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
