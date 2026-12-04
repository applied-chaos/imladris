<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sign-in provider's account for a Principal (ADR 0025).
 *
 * @property string $id
 * @property string $principal_id
 * @property string $provider
 * @property string $subject
 * @property string $username
 * @property string|null $email
 * @property bool $email_verified
 * @property bool $admin_claim
 * @property string|null $refresh_token
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Principal $principal
 */
final class Identity extends Model
{
    use HasUuids;

    protected $table = 'principal_identities';

    protected $guarded = [];

    protected $hidden = ['refresh_token'];

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    public function facts(): ProviderIdentity
    {
        return new ProviderIdentity(
            provider: $this->provider,
            subject: $this->subject,
            username: $this->username,
            displayName: $this->username,
            email: $this->email,
            emailVerified: $this->email_verified,
            adminClaim: $this->admin_claim,
        );
    }

    /** Takes what the provider says now; the refresh token only when it sent one. */
    public function absorb(ProviderIdentity $identity): self
    {
        $this->fill([
            'username' => $identity->username,
            'email' => $identity->email,
            'email_verified' => $identity->emailVerified,
            'admin_claim' => $identity->adminClaim,
        ]);
        if ($identity->refreshToken !== null) {
            $this->refresh_token = $identity->refreshToken;
        }

        return $this;
    }

    protected function casts(): array
    {
        return [
            'email_verified' => 'boolean',
            'admin_claim' => 'boolean',
            'refresh_token' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
