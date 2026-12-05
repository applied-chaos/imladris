<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The STIX 2.1 object types held as Reference Data (ADR 0008). */
#[TypeScript]
enum RefKind: string
{
    case ThreatActor = 'threat_actor';
    case IntrusionSet = 'intrusion_set';
    case AttackPattern = 'attack_pattern';
    case Vulnerability = 'vulnerability';
    case Malware = 'malware';
    case Tool = 'tool';

    public function codePrefix(): string
    {
        return $this->profile()->codePrefix;
    }

    public function codeWidth(): int
    {
        return $this->profile()->codeWidth;
    }

    public function format(int $number): string
    {
        return sprintf("%s-%0{$this->codeWidth()}d", $this->codePrefix(), $number);
    }

    public function label(): string
    {
        return match ($this) {
            self::ThreatActor => 'a Threat Actor',
            self::IntrusionSet => 'an Intrusion Set',
            self::AttackPattern => 'an Attack Pattern',
            self::Vulnerability => 'a Vulnerability',
            self::Malware => 'Malware',
            self::Tool => 'a Tool',
        };
    }

    public function stixType(): string
    {
        return str_replace('_', '-', $this->value);
    }

    /** @return array{pattern: string, message: string}|null how the external id is checked; null when the kind has none */
    public function externalIdRule(): ?array
    {
        $profile = $this->profile();

        return $profile->externalIdPattern === null ? null : ['pattern' => $profile->externalIdPattern, 'message' => $profile->externalIdMessage];
    }

    /** @return list<string> the attribute keys that apply to this kind */
    public function attributeKeys(): array
    {
        return [...array_keys($this->profile()->attributes), ...$this->profile()->localKeys, 'external_references'];
    }

    public function naturalKey(string $name, ?string $externalId): string
    {
        return $this->profile()->keyedByExternalId && $externalId !== null ? $externalId : mb_strtolower($name);
    }

    public function profile(): KindProfile
    {
        return match ($this) {
            self::ThreatActor => new KindProfile(
                'REF-TA', 2,
                ['aliases' => ['aliases', StixShape::Aliases], 'motivation' => ['primary_motivation', StixShape::Text], 'threat_actor_types' => ['threat_actor_types', StixShape::Strings]],
                ['aliases', 'motivation', 'threat_actor_types'],
                null, '', [],
            ),
            self::IntrusionSet => new KindProfile(
                'REF-IS', 2,
                ['aliases' => ['aliases', StixShape::Aliases], 'motivation' => ['primary_motivation', StixShape::Text]],
                ['aliases', 'motivation'],
                null, '', ['mitre-attack'],
            ),
            self::AttackPattern => new KindProfile(
                'REF-AP', 4,
                ['tactics' => ['kill_chain_phases', StixShape::Phases], 'platforms' => ['x_mitre_platforms', StixShape::Strings]],
                ['tactics', 'platforms'],
                ExternalId::ATTACK, 'An Attack Pattern needs an ATT&CK id such as T1110.003', ['mitre-attack', 'mitre-mobile-attack', 'mitre-ics-attack'],
                keyedByExternalId: true,
            ),
            self::Vulnerability => new KindProfile(
                'REF-VU', 4,
                ['cvss_score' => ['cvss_score', StixShape::Number], 'published' => ['published', StixShape::Text], 'products' => ['products', StixShape::Strings]],
                ['cvss_score', 'published', 'products'],
                ExternalId::CVE, 'A Vulnerability needs a CVE id such as CVE-2020-0796', ['cve'],
                namedByExternalId: true, keyedByExternalId: true,
                localKeys: ['description', 'cvss_vector', 'cvss_version', 'cwe', 'last_modified', 'vuln_status', 'cpes'],
            ),
            self::Malware => new KindProfile(
                'REF-MA', 4,
                [
                    'aliases' => ['aliases', StixShape::Aliases],
                    'platforms' => ['x_mitre_platforms', StixShape::Strings],
                    'is_family' => ['is_family', StixShape::Flag],
                    'malware_types' => ['malware_types', StixShape::Strings],
                ],
                ['aliases', 'platforms', 'is_family', 'malware_types'],
                ExternalId::SOFTWARE, 'A Malware ATT&CK software id looks like S0154', ['mitre-attack'],
                externalIdOptional: true,
            ),
            self::Tool => new KindProfile(
                'REF-TL', 4,
                [
                    'aliases' => ['aliases', StixShape::Aliases],
                    'platforms' => ['x_mitre_platforms', StixShape::Strings],
                    'tool_types' => ['tool_types', StixShape::Strings],
                ],
                ['aliases', 'platforms', 'tool_types'],
                ExternalId::SOFTWARE, 'A Tool ATT&CK software id looks like S0002', ['mitre-attack'],
                externalIdOptional: true,
            ),
        };
    }
}
