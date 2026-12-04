<?php

declare(strict_types=1);

namespace App\Stix;

use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;

/**
 * Reference Data as STIX objects (ADR 0021): the `stix_id` an item was loaded with is kept, an id is minted only when
 * none is stored. Reference Data is shared vocabulary, so these objects name the organisation as author and carry no marking.
 */
final class References
{
    /** @var array<string, string> item id to STIX id */
    private array $ids = [];

    public function __construct(private readonly Run $run) {}

    public function ref(ReferenceItem $item): string
    {
        if (isset($this->ids[$item->id])) {
            return $this->ids[$item->id];
        }
        $type = $item->kind->stixType();
        $id = $item->stix_id !== null && str_starts_with($item->stix_id, "{$type}--") ? $item->stix_id : Ids::own($type, $item->natural_key);
        $d = $item->details;
        $object = [
            'type' => $type,
            'spec_version' => '2.1',
            'id' => $id,
            'created_by_ref' => $this->run->organisation,
            'created' => Run::time($item->created_at ?? now()),
            'modified' => Run::time($item->updated_at ?? now()),
            'name' => $item->name,
            ...($item->description === '' ? [] : ['description' => $item->description]),
            ...$this->specific($item->kind, $d),
        ];
        $references = $this->externalReferences($item);
        if ($references !== []) {
            $object['external_references'] = $references;
        }

        return $this->ids[$item->id] = $this->run->add($object);
    }

    public function vulnerability(string $cve): ?string
    {
        $item = ReferenceItem::query()->where('kind', RefKind::Vulnerability)->where('external_id', $cve)->first();

        return $item === null ? null : $this->ref($item);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function specific(RefKind $kind, array $d): array
    {
        $list = static fn (string $key): array => is_array($d[$key] ?? null) ? array_values(array_filter($d[$key], is_string(...))) : [];
        $text = static fn (string $key): ?string => is_string($d[$key] ?? null) && $d[$key] !== '' ? $d[$key] : null;
        $out = match ($kind) {
            RefKind::ThreatActor => ['aliases' => $list('aliases'), 'primary_motivation' => $text('motivation'), 'threat_actor_types' => $list('threat_actor_types')],
            RefKind::IntrusionSet => ['aliases' => $list('aliases'), 'primary_motivation' => $text('motivation')],
            RefKind::AttackPattern => [
                'kill_chain_phases' => array_map(static fn (string $t): array => ['kill_chain_name' => 'mitre-attack', 'phase_name' => $t], $list('tactics')),
                'x_mitre_platforms' => $list('platforms'),
            ],
            RefKind::Vulnerability => ['cvss_score' => is_numeric($d['cvss_score'] ?? null) ? (float) $d['cvss_score'] : null, 'published' => $text('published'), 'products' => $list('products')],
        };

        return array_filter($out, static fn (mixed $v): bool => $v !== null && $v !== []);
    }

    /** @return list<array<string, string>> */
    private function externalReferences(ReferenceItem $item): array
    {
        $out = [];
        $add = static function (string $source, ?string $externalId, ?string $url, ?string $description) use (&$out): void {
            $key = $source.'|'.($externalId ?? '');
            $out[$key] ??= array_filter(['source_name' => $source, 'external_id' => $externalId, 'url' => $url, 'description' => $description], static fn (?string $v): bool => $v !== null && $v !== '');
        };
        if ($item->external_id !== null) {
            $add($item->kind === RefKind::Vulnerability ? 'cve' : 'mitre-attack', $item->external_id, null, null);
        }
        $given = $item->details['external_references'] ?? [];
        foreach (is_array($given) ? $given : [] as $r) {
            if (is_array($r) && is_string($r['source'] ?? null)) {
                $add($r['source'], is_string($r['external_id'] ?? null) ? $r['external_id'] : null, is_string($r['url'] ?? null) ? $r['url'] : null, is_string($r['description'] ?? null) ? $r['description'] : null);
            }
        }

        return array_values($out);
    }
}
