<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PrincipalFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property string $id
 * @property PrincipalKind $kind
 * @property string|null $issuer
 * @property string|null $subject
 * @property string $username
 * @property string $display_name
 * @property bool $is_admin
 * @property string|null $oidc_refresh_token
 * @property CarbonImmutable|null $groups_checked_at
 * @property CarbonImmutable $created_at
 */
final class Principal extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<PrincipalFactory> */
    use HasApiTokens, HasFactory, HasUuids;

    protected $guarded = [];

    protected $hidden = ['oidc_refresh_token'];

    protected function casts(): array
    {
        return [
            'kind' => PrincipalKind::class,
            'is_admin' => 'boolean',
            'oidc_refresh_token' => 'encrypted',
            'groups_checked_at' => 'immutable_datetime',
        ];
    }

    /** The Passport id of the bearer token behind this request, if any. */
    public function currentTokenId(): ?string
    {
        $token = $this->currentAccessToken();
        $id = $token instanceof AccessToken ? ($token->toArray()['oauth_access_token_id'] ?? null) : null;

        return is_string($id) ? $id : null;
    }
}
