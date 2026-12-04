<?php

declare(strict_types=1);

namespace App\ReferenceData\Sources;

use App\ReferenceData\ExternalId;
use App\ReferenceData\InvalidBundle;
use App\Stix\Ids;
use JsonException;

/**
 * The CISA Known Exploited Vulnerabilities catalogue as a STIX 2.1 bundle of Vulnerabilities. The CLI's
 * `parsers/kev.py` does the same; both must turn tests/Fixtures/reference/kev-sample.json into kev-sample.stix.json.
 */
final class KevCatalogue
{
    private const string CATALOGUE_URL = 'https://www.cisa.gov/known-exploited-vulnerabilities-catalog';

    /**
     * @return array{type: string, id: string, objects: list<array<string, mixed>>}
     *
     * @throws InvalidBundle
     */
    public static function toStix(string $json): array
    {
        try {
            $catalogue = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidBundle('Not valid JSON: '.$e->getMessage(), 0, $e);
        }
        $entries = is_array($catalogue) ? ($catalogue['vulnerabilities'] ?? null) : null;
        if (! is_array($entries)) {
            throw new InvalidBundle('This is not the CISA KEV catalogue (no vulnerabilities list)');
        }

        $objects = [];
        foreach ($entries as $entry) {
            if (is_array($entry) && ($object = self::vulnerability($entry)) !== null) {
                $objects[] = $object;
            }
        }
        $version = is_string($catalogue['catalogVersion'] ?? null) ? $catalogue['catalogVersion'] : '';

        return ['type' => 'bundle', 'id' => Ids::own('bundle', "cisa-kev|{$version}"), 'objects' => $objects];
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @return array<string, mixed>|null
     */
    private static function vulnerability(array $entry): ?array
    {
        $cve = strtoupper(self::text($entry, 'cveID'));
        if (preg_match(ExternalId::CVE, $cve) !== 1) {
            return null;
        }
        $added = self::text($entry, 'dateAdded');
        $timestamp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $added) === 1 ? "{$added}T00:00:00.000Z" : '1970-01-01T00:00:00.000Z';
        $product = implode(' ', array_filter([self::text($entry, 'vendorProject'), self::text($entry, 'product')], static fn (string $p): bool => $p !== ''));
        $facts = [$added !== '' ? "Added to the CISA KEV catalogue on {$added}." : ''];
        $ransomware = self::text($entry, 'knownRansomwareCampaignUse');
        if ($ransomware !== '') {
            $facts[] = "Known ransomware campaign use: {$ransomware}.";
        }
        $paragraphs = [self::text($entry, 'vulnerabilityName'), self::text($entry, 'shortDescription'), implode(' ', array_filter($facts, static fn (string $f): bool => $f !== ''))];

        $object = [
            'type' => 'vulnerability',
            'spec_version' => '2.1',
            'id' => Ids::own('vulnerability', $cve),
            'created' => $timestamp,
            'modified' => $timestamp,
            'name' => $cve,
            'description' => implode("\n\n", array_filter($paragraphs, static fn (string $p): bool => $p !== '')),
            'external_references' => [
                ['source_name' => 'cve', 'external_id' => $cve, 'url' => "https://www.cve.org/CVERecord?id={$cve}"],
                ['source_name' => 'cisa-kev', 'url' => self::CATALOGUE_URL],
            ],
        ];
        if ($product !== '') {
            $object['products'] = [$product];
        }

        return $object;
    }

    /** @param array<array-key, mixed> $entry */
    private static function text(array $entry, string $key): string
    {
        return is_string($entry[$key] ?? null) ? trim($entry[$key]) : '';
    }
}
