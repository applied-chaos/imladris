<?php

declare(strict_types=1);

namespace App\Nvd;

use App\ReferenceData\ExternalId;
use Carbon\CarbonImmutable;
use Throwable;

/** One `cve` object of NVD's JSON 2.0 (feed or API), cut down to the fields Reference Data takes. */
final readonly class NvdCve
{
    private const array METRICS = ['cvssMetricV40', 'cvssMetricV31', 'cvssMetricV30', 'cvssMetricV2'];

    /** @param array<string, mixed> $data description, cvss_score, cvss_vector, cvss_version, cwe, cpes, published, last_modified, vuln_status */
    public function __construct(
        public string $cveId,
        public CarbonImmutable $lastModified,
        public string $vulnStatus,
        public ?CarbonImmutable $published,
        public array $data,
    ) {}

    /** @param array<array-key, mixed> $cve */
    public static function parse(array $cve): ?self
    {
        $id = is_string($cve['id'] ?? null) ? strtoupper($cve['id']) : '';
        $modified = self::time($cve['lastModified'] ?? null);
        if (preg_match(ExternalId::CVE, $id) !== 1 || $modified === null) {
            return null;
        }
        $published = self::time($cve['published'] ?? null);
        $status = is_string($cve['vulnStatus'] ?? null) ? $cve['vulnStatus'] : 'Unknown';

        $data = array_filter([
            'description' => self::description($cve['descriptions'] ?? null),
            ...self::score($cve['metrics'] ?? null),
            'cwe' => self::cwe($cve['weaknesses'] ?? null),
            'cpes' => self::cpes($cve['configurations'] ?? null),
            'published' => $published?->format(self::FORMAT),
            'last_modified' => $modified->format(self::FORMAT),
            'vuln_status' => $status,
        ], static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);

        return new self($id, $modified, $status, $published, $data);
    }

    public const string FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            // NVD times carry no zone and are UTC.
            return new CarbonImmutable($value, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    private static function description(mixed $descriptions): string
    {
        $first = '';
        foreach (is_array($descriptions) ? $descriptions : [] as $d) {
            if (is_array($d) && is_string($d['value'] ?? null)) {
                if (($d['lang'] ?? null) === 'en') {
                    return $d['value'];
                }
                $first = $first === '' ? $d['value'] : $first;
            }
        }

        return $first;
    }

    /** @return array{cvss_score?: float, cvss_vector?: string, cvss_version?: string} newest CVSS version first */
    private static function score(mixed $metrics): array
    {
        foreach (self::METRICS as $key) {
            $entries = is_array($metrics) && is_array($metrics[$key] ?? null) ? $metrics[$key] : [];
            // Primary (NVD's own) scoring is listed first; the secondary source's follows.
            usort($entries, static fn (mixed $a, mixed $b): int => (is_array($b) && ($b['type'] ?? '') === 'Primary') <=> (is_array($a) && ($a['type'] ?? '') === 'Primary'));
            foreach ($entries as $entry) {
                $cvss = is_array($entry) && is_array($entry['cvssData'] ?? null) ? $entry['cvssData'] : null;
                if ($cvss !== null && (is_int($cvss['baseScore'] ?? null) || is_float($cvss['baseScore'] ?? null))) {
                    return array_filter([
                        'cvss_score' => (float) $cvss['baseScore'],
                        'cvss_vector' => is_string($cvss['vectorString'] ?? null) ? $cvss['vectorString'] : null,
                        'cvss_version' => is_string($cvss['version'] ?? null) ? $cvss['version'] : null,
                    ], static fn (mixed $v): bool => $v !== null);
                }
            }
        }

        return [];
    }

    /** @return list<string> */
    private static function cwe(mixed $weaknesses): array
    {
        $out = [];
        foreach (is_array($weaknesses) ? $weaknesses : [] as $weakness) {
            foreach (is_array($weakness) && is_array($weakness['description'] ?? null) ? $weakness['description'] : [] as $d) {
                if (is_array($d) && is_string($d['value'] ?? null) && preg_match('/^CWE-\d+$/', $d['value']) === 1) {
                    $out[$d['value']] = true;
                }
            }
        }

        return array_keys($out);
    }

    /** @return list<string> the distinct vulnerable CPE match strings, without version ranges */
    private static function cpes(mixed $configurations): array
    {
        $out = [];
        $walk = static function (mixed $nodes) use (&$walk, &$out): void {
            foreach (is_array($nodes) ? $nodes : [] as $node) {
                if (! is_array($node)) {
                    continue;
                }
                foreach (is_array($node['cpeMatch'] ?? null) ? $node['cpeMatch'] : [] as $match) {
                    if (is_array($match) && ($match['vulnerable'] ?? false) === true && is_string($match['criteria'] ?? null)) {
                        $out[$match['criteria']] = true;
                    }
                }
                $walk($node['children'] ?? null);
            }
        };
        foreach (is_array($configurations) ? $configurations : [] as $configuration) {
            $walk(is_array($configuration) ? ($configuration['nodes'] ?? null) : null);
        }

        return array_map(strval(...), array_keys($out));
    }
}
