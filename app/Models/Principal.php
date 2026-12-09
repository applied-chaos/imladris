<?php

declare(strict_types=1);

namespace App\Models;

use App\Accounts\AvatarChoice;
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
 * @property string $username
 * @property string $display_name
 * @property string|null $preferred_name
 * @property AvatarChoice $avatar_choice
 * @property string|null $provider_avatar_hash
 * @property string|null $provider_avatar_url_hash
 * @property string|null $provider_avatar_identity_id
 * @property string|null $upload_avatar_hash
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

    /** Mirrors the column default, so a model that was just created and not reloaded has a choice too. */
    protected $attributes = ['avatar_choice' => 'provider'];

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'avatar_choice' => AvatarChoice::class,
            'groups_checked_at' => 'immutable_datetime',
        ];
    }

    /** What people see: the name they chose, else the one their sign-in provider gave. */
    public function effectiveName(): string
    {
        return $this->preferred_name ?? $this->display_name;
    }

    /** Agents are their own Principal kind (ADR 0043); until that kind exists every Principal is a person. */
    public function isAgent(): bool
    {
        return false;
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
