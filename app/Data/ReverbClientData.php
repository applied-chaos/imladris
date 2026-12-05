<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The address (APP_URL) and key a browser's Echo client connects to, shared as the `reverb` Inertia prop. Never carries the app secret. */
#[TypeScript]
final class ReverbClientData extends Data
{
    public function __construct(
        public string $key,
        public string $host,
        public int $port,
        public string $scheme,
    ) {}

    /** The browser connects to the app's own address (ADR 0026): host, port and scheme come from `app.url`. Null unless broadcasting is Reverb, an app key is set and APP_URL has a host. */
    public static function fromConfig(): ?self
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }
        $key = config('broadcasting.connections.reverb.key');
        if (! is_string($key) || $key === '') {
            return null;
        }
        $appUrl = config('app.url');
        $url = is_string($appUrl) ? parse_url($appUrl) : false;
        if ($url === false || ! isset($url['host'])) {
            return null;
        }
        $scheme = ($url['scheme'] ?? 'https') === 'http' ? 'http' : 'https';

        return new self($key, $url['host'], $url['port'] ?? ($scheme === 'https' ? 443 : 80), $scheme);
    }
}
