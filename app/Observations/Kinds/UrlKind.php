<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\InfrastructureType;

final class UrlKind extends KindDefinition
{
    private const string PATTERN = '~^([a-z][a-z0-9+.-]*)://(?:([^/?#@\s]*)@)?(\[[0-9a-f:.]+\]|[^/?#:@\s\[\]]+)(?::(\d*))?([^?#\s]*)(\?[^#\s]*)?(#\S*)?$~i';

    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443, 'ftp' => 21, 'ws' => 80, 'wss' => 443];

    public function rules(): array
    {
        return [
            'value' => ['required', 'string', 'max:5000', static function (string $attribute, mixed $value, callable $fail): void {
                if (! is_string($value) || self::canonical($value) === null) {
                    $fail('Not an absolute URL such as https://example.com/path.');
                }
            }],
            ...InfrastructureType::rules(),
        ];
    }

    public function normalise(array $valid): array
    {
        $value = $valid['value'] ?? null;

        return ['value' => is_string($value) ? (self::canonical($value) ?? '') : '', ...InfrastructureType::normalise($valid)];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['value'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['value'] ?? null);
    }

    /** The host of a canonical URL, the name a Domain Name or IP Address would be keyed by; null when it has none. */
    public static function host(string $url): ?string
    {
        if (preg_match(self::PATTERN, $url, $m) !== 1) {
            return null;
        }
        $host = $m[3];

        return str_starts_with($host, '[') ? trim($host, '[]') : $host;
    }

    /** Scheme and host lower-cased, trailing dot, default port and fragment dropped; userinfo, path and query kept as written (ADR 0029). */
    private static function canonical(string $url): ?string
    {
        if (preg_match(self::PATTERN, trim($url), $m) !== 1) {
            return null;
        }
        $scheme = strtolower($m[1]);
        $host = rtrim(strtolower($m[3]), '.');
        $port = $m[4];
        if ($host === '' || ($port !== '' && (int) $port > 65535)) {
            return null;
        }
        $keepPort = $port !== '' && (self::DEFAULT_PORTS[$scheme] ?? null) !== (int) $port;

        return $scheme.'://'.($m[2] !== '' ? $m[2].'@' : '').$host.($keepPort ? ':'.(int) $port : '').$m[5].($m[6] ?? '');
    }
}
