<?php

declare(strict_types=1);

namespace App\ReferenceData;

use JsonException;

/**
 * Reads the Reference Data kinds out of a STIX 2.1 bundle (MITRE ATT&CK, NVD and similar). Objects of other types are
 * ignored; revoked, deprecated or unusable ones of ours are counted as skipped.
 */
final readonly class StixBundle
{
    /**
     * @param  list<StixObject>  $objects
     * @param  list<array{id: string, type: RelationType, source: string, target: string}>  $relationships
     */
    private function __construct(public array $objects, public array $relationships, public int $skipped) {}

    /** @throws InvalidBundle */
    public static function parse(string $json): self
    {
        try {
            $bundle = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidBundle('Not valid JSON: '.$e->getMessage(), 0, $e);
        }
        if (! is_array($bundle) || ($bundle['type'] ?? null) !== 'bundle') {
            throw new InvalidBundle('Not a STIX 2.1 bundle (expected type: bundle)');
        }
        $raw = $bundle['objects'] ?? null;
        if (! is_array($raw)) {
            throw new InvalidBundle('The bundle has no objects');
        }

        $objects = [];
        $relationships = [];
        $skipped = 0;
        foreach ($raw as $entry) {
            if (! is_array($entry) || ! is_string($entry['type'] ?? null) || ! is_string($entry['id'] ?? null)) {
                continue;
            }
            if ($entry['type'] === 'relationship') {
                $relationship = self::relationship($entry);
                if ($relationship !== null) {
                    $relationships[] = $relationship;
                }

                continue;
            }
            $kind = self::kindOf($entry['type']);
            if ($kind === null) {
                continue;
            }
            $object = self::revoked($entry) ? null : self::object($kind, $entry['id'], $entry);
            if ($object === null) {
                $skipped++;
            } else {
                $objects[] = $object;
            }
        }

        return new self($objects, $relationships, $skipped);
    }

    private static function kindOf(string $type): ?RefKind
    {
        foreach (RefKind::cases() as $kind) {
            if ($kind->stixType() === $type) {
                return $kind;
            }
        }

        return null;
    }

    /** @param array<array-key, mixed> $entry */
    private static function revoked(array $entry): bool
    {
        return ($entry['revoked'] ?? false) === true || ($entry['x_mitre_deprecated'] ?? false) === true;
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @return array{id: string, type: RelationType, source: string, target: string}|null
     */
    private static function relationship(array $entry): ?array
    {
        $type = RelationType::tryFrom(self::string($entry['relationship_type'] ?? null));
        $source = self::string($entry['source_ref'] ?? null);
        $target = self::string($entry['target_ref'] ?? null);

        return $type === null || $source === '' || $target === '' || self::revoked($entry)
            ? null
            : ['id' => self::string($entry['id'] ?? null), 'type' => $type, 'source' => $source, 'target' => $target];
    }

    /** @param array<array-key, mixed> $entry */
    private static function object(RefKind $kind, string $stixId, array $entry): ?StixObject
    {
        $name = mb_substr(trim(self::string($entry['name'] ?? null)), 0, 255);
        $references = self::references($entry['external_references'] ?? null);
        $attributes = ['external_references' => $references];

        switch ($kind) {
            case RefKind::AttackPattern:
                $external = self::externalId($references, ['mitre-attack', 'mitre-mobile-attack', 'mitre-ics-attack']);
                if ($external === null || preg_match('/^T\d{4}(\.\d{3})?$/', $external) !== 1) {
                    return null;
                }
                $phases = [];
                foreach (is_array($entry['kill_chain_phases'] ?? null) ? $entry['kill_chain_phases'] : [] as $phase) {
                    if (is_array($phase) && is_string($phase['phase_name'] ?? null)) {
                        $phases[] = $phase['phase_name'];
                    }
                }
                $attributes += ['tactics' => $phases, 'platforms' => self::strings($entry['x_mitre_platforms'] ?? null)];
                $key = $external;
                $name = $name === '' ? $external : $name;
                break;
            case RefKind::Vulnerability:
                $external = strtoupper(self::externalId($references, ['cve']) ?? $name);
                if (preg_match('/^CVE-\d{4}-\d{4,}$/', $external) !== 1) {
                    return null;
                }
                $key = $external;
                $name = $external;
                break;
            case RefKind::IntrusionSet:
            case RefKind::ThreatActor:
                if ($name === '') {
                    return null;
                }
                $external = $kind === RefKind::IntrusionSet ? self::externalId($references, ['mitre-attack']) : null;
                $key = mb_strtolower($name);
                $attributes += [
                    'aliases' => array_values(array_filter(self::strings($entry['aliases'] ?? null), static fn (string $alias): bool => $alias !== $name)),
                    'motivation' => self::string($entry['primary_motivation'] ?? null),
                ];
                if ($kind === RefKind::ThreatActor) {
                    $attributes['threat_actor_types'] = self::strings($entry['threat_actor_types'] ?? null);
                }
                break;
        }

        return new StixObject($kind, $stixId, $name, self::string($entry['description'] ?? null), $key, $external, $attributes);
    }

    /** @return list<array{source: string, external_id: string, url: string, description: string}> */
    private static function references(mixed $raw): array
    {
        $all = [];
        foreach (is_array($raw) ? $raw : [] as $reference) {
            if (is_array($reference)) {
                $all[] = [
                    'source' => self::string($reference['source_name'] ?? null),
                    'external_id' => self::string($reference['external_id'] ?? null),
                    'url' => self::string($reference['url'] ?? null),
                    'description' => self::string($reference['description'] ?? null),
                ];
            }
        }

        return $all;
    }

    /**
     * @param  list<array{source: string, external_id: string, url: string, description: string}>  $references
     * @param  list<string>  $sources
     */
    private static function externalId(array $references, array $sources): ?string
    {
        foreach ($references as $reference) {
            if (in_array($reference['source'], $sources, true) && $reference['external_id'] !== '') {
                return $reference['external_id'];
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? $value : [], is_string(...)));
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
