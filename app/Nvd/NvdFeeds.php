<?php

declare(strict_types=1);

namespace App\Nvd;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/** The feeds NVD publishes: one per year plus `modified`. */
final class NvdFeeds
{
    public const string MODIFIED = 'nvdcve-2.0-modified';

    /** @return list<string> yearly feed names, oldest first */
    public static function yearly(?CarbonImmutable $now = null): array
    {
        $first = config('nvd.first_year');
        $year = (int) ($now ?? Date::now())->format('Y');

        return array_map(static fn (int $y): string => "nvdcve-2.0-{$y}", range(is_int($first) ? $first : 2002, $year));
    }

    /**
     * @param  'all'|'modified'|'yearly'  $only
     * @return list<string> yearly feeds first, so `modified` is applied last
     */
    public static function names(string $only = 'all'): array
    {
        return match ($only) {
            'modified' => [self::MODIFIED],
            'yearly' => self::yearly(),
            default => [...self::yearly(), self::MODIFIED],
        };
    }

    /** @return array{sha256: string, modified: CarbonImmutable|null}|null null when the text holds no SHA-256 */
    public static function parseMeta(string $meta): ?array
    {
        $fields = [];
        foreach (preg_split('/\R/', $meta) ?: [] as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $fields[trim($parts[0])] = trim($parts[1]);
            }
        }
        $sha = strtolower($fields['sha256'] ?? '');
        if (preg_match('/^[0-9a-f]{64}$/', $sha) !== 1) {
            return null;
        }
        try {
            $modified = isset($fields['lastModifiedDate']) ? new CarbonImmutable($fields['lastModifiedDate']) : null;
        } catch (\Throwable) {
            $modified = null;
        }

        return ['sha256' => $sha, 'modified' => $modified];
    }
}
