<?php

declare(strict_types=1);

namespace App\ReferenceData\Sources;

use App\ReferenceData\InvalidBundle;

/** Where `reference-data:import` takes Reference Data from; every source ends as a STIX 2.1 bundle (ADR 0011). */
enum ReferenceSource: string
{
    case Attack = 'attack';
    case Kev = 'kev';
    case Stix = 'stix';

    public function label(): string
    {
        return match ($this) {
            self::Attack => 'MITRE ATT&CK Enterprise',
            self::Kev => 'CISA KEV catalogue',
            self::Stix => 'STIX bundle',
        };
    }

    public function url(): ?string
    {
        return match ($this) {
            self::Attack => 'https://raw.githubusercontent.com/mitre-attack/attack-stix-data/master/enterprise-attack/enterprise-attack.json',
            self::Kev => 'https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json',
            self::Stix => null,
        };
    }

    /** @throws InvalidBundle */
    public function toStix(string $raw): string
    {
        return match ($this) {
            self::Attack, self::Stix => $raw,
            self::Kev => json_encode(KevCatalogue::toStix($raw), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
