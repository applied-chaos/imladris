<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use App\Data\EstateVulnerabilityData;
use App\Entities\Entity;
use App\Estate\StateValue;

/**
 * Vulnerability Instance counts per canonical Entity for the Estate overview, from the Instances and State Assertions one viewer may
 * read. An Instance recorded on an Entity that was later merged counts for the Entity it was merged into (ADR 0047). Built per request.
 */
final readonly class EntityVulnerabilities
{
    /** @param array<string, EstateVulnerabilityData> $byEntity */
    private function __construct(private array $byEntity) {}

    public static function of(InstancePresenter $presenter): self
    {
        $stored = [];
        foreach ($presenter->visible()->get(['vulnerability_instances.id', 'vulnerability_instances.entity_id']) as $instance) {
            $stored[$instance->id] = $instance->entity_id;
        }
        $merged = [];
        foreach (Entity::query()->whereIn('id', array_unique(array_values($stored)))->whereNotNull('merged_into')->get(['id', 'merged_into']) as $entity) {
            $merged[$entity->id] = (string) $entity->merged_into;
        }
        $readings = $presenter->readings();

        /** @var array<string, array<string, int>> $counts */
        $counts = [];
        foreach ($stored as $instanceId => $entityId) {
            $canonical = $merged[$entityId] ?? $entityId;
            $row = $counts[$canonical] ?? ['instances' => 0, 'exposed' => 0, 'suspected' => 0, 'confirmed' => 0, 'remediated' => 0, 'verified' => 0, 'pending' => 0];
            $row['instances']++;
            $row['exposed'] += $readings->value($instanceId, VulnerabilityDimension::Exposure) === StateValue::Exposed ? 1 : 0;
            $exploitation = $readings->value($instanceId, VulnerabilityDimension::Exploitation);
            $row['suspected'] += $exploitation === StateValue::Suspected ? 1 : 0;
            $row['confirmed'] += $exploitation === StateValue::Confirmed ? 1 : 0;
            $remediation = $readings->value($instanceId, VulnerabilityDimension::Remediation);
            $row['remediated'] += $remediation === StateValue::Remediated ? 1 : 0;
            $row['verified'] += $remediation === StateValue::Verified ? 1 : 0;
            $row['pending'] += $readings->hasPending($instanceId) ? 1 : 0;
            $counts[$canonical] = $row;
        }

        return new self(array_map(static fn (array $c): EstateVulnerabilityData => new EstateVulnerabilityData(
            $c['instances'], $c['exposed'], $c['suspected'], $c['confirmed'], $c['remediated'], $c['verified'], $c['pending'],
        ), $counts));
    }

    public function forEntity(string $entityId): EstateVulnerabilityData
    {
        return $this->byEntity[$entityId] ?? new EstateVulnerabilityData(0, 0, 0, 0, 0, 0, 0);
    }

    /** @return list<string> canonical Entity ids with at least one readable Instance */
    public function entitiesWithInstances(): array
    {
        return array_keys($this->byEntity);
    }
}
