<?php

declare(strict_types=1);

namespace App\Observations;

/** STIX `infrastructure-type-ov` (ADR 0029). Being attacked is not a type: that is `targets` and `compromises`. */
enum InfrastructureType: string
{
    case Amplification = 'amplification';
    case Anonymization = 'anonymization';
    case Botnet = 'botnet';
    case CommandAndControl = 'command-and-control';
    case Control = 'control';
    case Exfiltration = 'exfiltration';
    case HostingMalware = 'hosting-malware';
    case HostingTargetLists = 'hosting-target-lists';
    case Phishing = 'phishing';
    case Reconnaissance = 'reconnaissance';
    case Staging = 'staging';
    case Undefined = 'undefined';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t): string => $t->value, self::cases());
    }

    /**
     * Rules for the `infrastructure_types` field.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'infrastructure_types' => ['nullable', 'array'],
            'infrastructure_types.*' => ['string', 'in:'.implode(',', self::values())],
        ];
    }

    /**
     * The stored field: deduplicated, in the order given, and absent when empty so untyped Observations stay as they were.
     *
     * @param  array<string, mixed>  $valid
     * @return array{}|array{infrastructure_types: list<string>}
     */
    public static function normalise(array $valid): array
    {
        $types = is_array($valid['infrastructure_types'] ?? null) ? array_filter($valid['infrastructure_types'], is_string(...)) : [];

        return $types === [] ? [] : ['infrastructure_types' => array_values(array_unique($types))];
    }
}
