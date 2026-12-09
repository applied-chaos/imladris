<?php

declare(strict_types=1);

namespace App\Models;

use App\Accounts\AvatarChoice;
use App\Auth\Identity;
use App\Timeline\Track;
use Carbon\CarbonImmutable;
use Database\Factories\PrincipalFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property PrincipalKind $kind
 * @property Track|null $default_track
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
    protected $attributes = ['avatar_choice' => 'provider', 'kind' => 'person'];

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'kind' => PrincipalKind::class,
            'avatar_choice' => AvatarChoice::class,
            'default_track' => Track::class,
            'groups_checked_at' => 'immutable_datetime',
        ];
    }

    /** What people see: the name they chose, else the one their sign-in provider gave. */
    public function effectiveName(): string
    {
        return $this->preferred_name ?? $this->display_name;
    }

    public function isAgent(): bool
    {
        return $this->kind === PrincipalKind::Agent;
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

    /** @return Builder<self> */
    public static function agents(): Builder
    {
        return self::query()->where('kind', PrincipalKind::Agent->value)->orderBy('created_at')->orderBy('id');
    }
}
