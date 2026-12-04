<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\Identity;
use Carbon\CarbonImmutable;
use Database\Factories\PrincipalFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property string $id
 * @property PrincipalKind $kind
 * @property string $username
 * @property string $display_name
 * @property bool $is_admin
 * @property CarbonImmutable|null $groups_checked_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Identity> $identities
 */
final class Principal extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<PrincipalFactory> */
    use HasApiTokens, HasFactory, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => PrincipalKind::class,
            'is_admin' => 'boolean',
            'groups_checked_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Identity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(Identity::class);
    }

    /** The Passport id of the bearer token behind this request, if any. */
    public function currentTokenId(): ?string
    {
        $token = $this->currentAccessToken();
        $id = $token instanceof AccessToken ? ($token->toArray()['oauth_access_token_id'] ?? null) : null;

        return is_string($id) ? $id : null;
    }
}
