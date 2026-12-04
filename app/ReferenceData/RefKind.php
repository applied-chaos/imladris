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

    public function codePrefix(): string
    {
        return match ($this) {
            self::ThreatActor => 'REF-TA',
            self::IntrusionSet => 'REF-IS',
            self::AttackPattern => 'REF-AP',
            self::Vulnerability => 'REF-VU',
        };
    }

    public function codeWidth(): int
    {
        return match ($this) {
            self::ThreatActor, self::IntrusionSet => 2,
            self::AttackPattern, self::Vulnerability => 4,
        };
    }

    public function format(int $number): string
    {
        return sprintf("%s-%0{$this->codeWidth()}d", $this->codePrefix(), $number);
    }

    public function stixType(): string
    {
        return str_replace('_', '-', $this->value);
    }

    /** @return array{pattern: string, message: string}|null how the external id is checked; null when the kind has none */
    public function externalIdRule(): ?array
    {
        return match ($this) {
            self::AttackPattern => ['pattern' => ExternalId::ATTACK, 'message' => 'An Attack Pattern needs an ATT&CK id such as T1110.003'],
            self::Vulnerability => ['pattern' => ExternalId::CVE, 'message' => 'A Vulnerability needs a CVE id such as CVE-2020-0796'],
            self::ThreatActor, self::IntrusionSet => null,
        };
    }

    /** @return list<string> the attribute keys that apply to this kind */
    public function attributeKeys(): array
    {
        return match ($this) {
            self::ThreatActor => ['aliases', 'motivation', 'threat_actor_types', 'external_references'],
            self::IntrusionSet => ['aliases', 'motivation', 'external_references'],
            self::AttackPattern => ['tactics', 'platforms', 'external_references'],
            self::Vulnerability => ['cvss_score', 'published', 'products', 'external_references'],
        };
    }
}
