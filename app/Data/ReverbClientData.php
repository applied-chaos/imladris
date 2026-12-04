<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The public address and key a browser's Echo client connects to, shared as the `reverb` Inertia prop. Never carries the app secret. */
#[TypeScript]
final class ReverbClientData extends Data
{
    public function __construct(
        public string $key,
        public string $host,
        public int $port,
        public string $scheme,
    ) {}

    /** Reads `broadcasting.connections.reverb.public`, the browser-facing address. Null unless broadcasting is Reverb and an app key is set. */
    public static function fromConfig(): ?self
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }
        $key = config('broadcasting.connections.reverb.key');
        if (! is_string($key) || $key === '') {
            return null;
        }
        $host = config('broadcasting.connections.reverb.public.host');
        $port = config('broadcasting.connections.reverb.public.port', 443);
        $scheme = config('broadcasting.connections.reverb.public.scheme', 'https');

        return new self(
            $key,
            is_string($host) ? $host : '',
            is_numeric($port) ? (int) $port : 443,
            is_string($scheme) && $scheme !== '' ? $scheme : 'https',
        );
    }
}
