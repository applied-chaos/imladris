<?php

declare(strict_types=1);

namespace App\Data;

use App\Accounts\AvatarChoice;
use App\Accounts\Avatars;
use App\Auth\Identity;
use App\Models\Principal;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The signed-in person's own profile. `display_name` is what everyone sees (the chosen name, else `provider_name`);
 * `avatar_url` is the picture in use and the two `*_avatar_url` fields are the copies they can switch between.
 */
#[TypeScript]
final class AccountData extends Data
{
    /** @param  list<AccountIdentityData>  $identities */
    public function __construct(
        public string $username,
        public string $display_name,
        public string $provider_name,
        public ?string $preferred_name,
        public AvatarChoice $avatar_choice,
        public ?string $avatar_url,
        public ?string $provider_avatar_url,
        public ?string $upload_avatar_url,
        #[DataCollectionOf(AccountIdentityData::class)]
        public array $identities,
    ) {}

    public static function fromPrincipal(Principal $principal, Avatars $avatars): self
    {
        return new self(
            $principal->username,
            $principal->effectiveName(),
            $principal->display_name,
            $principal->preferred_name,
            $principal->avatar_choice,
            $avatars->activeUrl($principal),
            $avatars->url($principal, $principal->provider_avatar_hash),
            $avatars->url($principal, $principal->upload_avatar_hash),
            array_values($principal->identities()->orderBy('created_at')->get()->map(
                static fn (Identity $i): AccountIdentityData => new AccountIdentityData($i->provider, $i->username),
            )->all()),
        );
    }
}
