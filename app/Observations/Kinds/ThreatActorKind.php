<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class ThreatActorKind extends KindDefinition
{
    private const TYPES = [
        'activist', 'competitor', 'crime-syndicate', 'criminal', 'hacker', 'insider-accidental', 'insider-disgruntled',
        'nation-state', 'sensationalist', 'spy', 'terrorist', 'unknown',
    ];

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'threat_actor_types' => ['nullable', 'array'],
            'threat_actor_types.*' => ['string', 'in:'.implode(',', self::TYPES)],
        ];
    }

    public function normalise(array $valid): array
    {
        $types = is_array($valid['threat_actor_types'] ?? null) ? array_filter($valid['threat_actor_types'], is_string(...)) : [];

        return [
            'name' => self::text($valid['name'] ?? null),
            'threat_actor_types' => array_values(array_unique($types)),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return mb_strtolower(self::text($details['name'] ?? null));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }
}
