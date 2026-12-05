<?php

declare(strict_types=1);

namespace App\Accounts;

use App\Auth\Identity;
use App\Models\Principal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Our own copy of each avatar, on the default disk at `avatars/{principal id}/{provider|upload}.webp`.
 * Pictures are fetched server-side and never hotlinked, so no third party sees a user's browser.
 */
final class Avatars
{
    public const int MAX_FETCH_BYTES = 2 * 1024 * 1024;

    public const int MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

    /** Fetches the provider's picture and keeps it; a failure is logged and the previous copy stays. Never throws. */
    public function refreshFromProvider(Principal $principal, Identity $identity, ?string $url, bool $skipUnchanged = false): void
    {
        if ($url === null || $url === '') {
            return;
        }
        if ($principal->provider_avatar_identity_id !== null && $principal->provider_avatar_identity_id !== $identity->id) {
            return;
        }
        $urlHash = hash('sha256', $url);
        if ($skipUnchanged && $principal->provider_avatar_hash !== null && $principal->provider_avatar_url_hash === $urlHash) {
            return;
        }

        try {
            $webp = AvatarImage::normalise($this->fetch($url));
            $this->put($principal, AvatarSource::Provider, $webp);
            $principal->forceFill([
                'provider_avatar_hash' => hash('sha256', $webp),
                'provider_avatar_url_hash' => $urlHash,
                'provider_avatar_identity_id' => $identity->id,
            ])->save();
        } catch (Throwable $e) {
            Log::warning('Provider avatar not kept', ['provider' => $identity->provider, 'exception' => $e::class, 'message' => $e->getMessage()]);
        }
    }

    /** @throws InvalidAvatar */
    public function storeUpload(Principal $principal, string $bytes): void
    {
        $webp = AvatarImage::normalise($bytes);
        $this->put($principal, AvatarSource::Upload, $webp);
        $principal->forceFill(['upload_avatar_hash' => hash('sha256', $webp), 'avatar_choice' => AvatarChoice::Upload])->save();
    }

    /** Deletes the upload; the choice falls back to the provider's copy, else initials. */
    public function removeUpload(Principal $principal): void
    {
        Storage::delete($this->path($principal, AvatarSource::Upload));
        $principal->forceFill([
            'upload_avatar_hash' => null,
            'avatar_choice' => $principal->avatar_choice === AvatarChoice::Upload
                ? ($principal->provider_avatar_hash !== null ? AvatarChoice::Provider : AvatarChoice::None)
                : $principal->avatar_choice,
        ])->save();
    }

    /** @throws InvalidAvatar */
    public function choose(Principal $principal, AvatarChoice $choice): void
    {
        $missing = match ($choice) {
            AvatarChoice::Provider => $principal->provider_avatar_hash === null,
            AvatarChoice::Upload => $principal->upload_avatar_hash === null,
            AvatarChoice::None => false,
        };
        if ($missing) {
            throw new InvalidAvatar("There is no {$choice->value} picture to use.");
        }
        $principal->forceFill(['avatar_choice' => $choice])->save();
    }

    /** The hash of the picture shown for this person, or null for initials. */
    public function activeHash(Principal $principal): ?string
    {
        return match ($principal->avatar_choice) {
            AvatarChoice::Provider => $principal->provider_avatar_hash,
            AvatarChoice::Upload => $principal->upload_avatar_hash,
            AvatarChoice::None => null,
        };
    }

    /** Relative URL carrying the content hash, so it can be cached for good and changes when the picture does. */
    public function url(Principal $principal, ?string $hash): ?string
    {
        return $hash === null ? null : route('avatars.show', ['principal' => $principal->id, 'hash' => $hash], false);
    }

    public function activeUrl(Principal $principal): ?string
    {
        return $this->url($principal, $this->activeHash($principal));
    }

    /** The stored copy whose hash is `$hash`, if it is one of this person's. */
    public function sourceFor(Principal $principal, string $hash): ?AvatarSource
    {
        return match (true) {
            $principal->provider_avatar_hash === $hash => AvatarSource::Provider,
            $principal->upload_avatar_hash === $hash => AvatarSource::Upload,
            default => null,
        };
    }

    public function path(Principal $principal, AvatarSource $source): string
    {
        return "avatars/{$principal->id}/{$source->value}.webp";
    }

    /** @throws InvalidAvatar */
    private function fetch(string $url): string
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new InvalidAvatar('Avatar URLs must use https.');
        }

        try {
            $response = Http::timeout(4)->connectTimeout(3)->withOptions([
                'allow_redirects' => ['max' => 3, 'protocols' => ['https']],
                'progress' => static function (int $total, int $downloaded): void {
                    if ($downloaded > self::MAX_FETCH_BYTES) {
                        throw new InvalidAvatar('The picture is too large.');
                    }
                },
            ])->get($url)->throw();
        } catch (ConnectionException|RequestException $e) {
            throw new InvalidAvatar('The picture could not be fetched.', previous: $e);
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_FETCH_BYTES) {
            throw new InvalidAvatar('The picture is too large.');
        }

        return $body;
    }

    private function put(Principal $principal, AvatarSource $source, string $webp): void
    {
        Storage::put($this->path($principal, $source), $webp);
    }
}
