<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Models\Principal;
use App\Nvd\NvdVulnerabilities;
use Illuminate\Support\Facades\DB;

/** Writes a parsed bundle into Reference Data in one transaction. Loading the same bundle again changes nothing. */
final class LoadStixBundle
{
    private const int CHUNK = 500;

    public function __construct(private readonly ReferenceItems $items) {}

    /** @return array{counts: array<string, int>, skipped: int} */
    public function __invoke(StixBundle $bundle, Principal $author): array
    {
        return DB::transaction(function () use ($bundle, $author): array {
            // Serialises imports so two never take the per-kind code locks in opposite orders.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['reference-import']);

            $counts = array_fill_keys(array_map(static fn (RefKind $k): string => $k->value, RefKind::cases()), 0) + ['relations' => 0];
            $byStix = [];
            $last = [];
            foreach (array_chunk($bundle->objects, self::CHUNK) as $chunk) {
                $known = $this->known($chunk);
                foreach ($chunk as $object) {
                    $item = $known['stix'][$object->stixId] ?? $known['key'][$object->kind->value.'|'.$object->naturalKey] ?? null;
                    if ($item === null) {
                        $item = $this->create($object, $author, $last);
                        $known['stix'][$object->stixId] = $known['key'][$object->kind->value.'|'.$object->naturalKey] = $item;
                        $counts[$object->kind->value]++;
                    } elseif ($this->update($item, $object, $author)) {
                        $counts[$object->kind->value]++;
                    }
                    $byStix[$object->stixId] = $item;
                }
            }
            $counts['relations'] = $this->relate($bundle, $byStix, $author);

            return ['counts' => $counts, 'skipped' => $bundle->skipped];
        });
    }

    /**
     * @param  list<StixObject>  $objects
     * @return array{stix: array<string, ReferenceItem>, key: array<string, ReferenceItem>}
     */
    private function known(array $objects): array
    {
        $existing = ReferenceItem::query()->where(function ($q) use ($objects): void {
            $q->whereIn('stix_id', array_map(static fn (StixObject $o): string => $o->stixId, $objects));
            foreach (RefKind::cases() as $kind) {
                $keys = array_values(array_unique(array_map(
                    static fn (StixObject $o): string => $o->naturalKey,
                    array_filter($objects, static fn (StixObject $o): bool => $o->kind === $kind),
                )));
                if ($keys !== []) {
                    $q->orWhere(static fn ($w) => $w->where('kind', $kind)->whereIn('natural_key', $keys));
                }
            }
        })->get();

        $known = ['stix' => [], 'key' => []];
        foreach ($existing as $item) {
            if ($item->stix_id !== null) {
                $known['stix'][$item->stix_id] = $item;
            }
            $known['key'][$item->kind->value.'|'.$item->natural_key] = $item;
        }

        return $known;
    }

    /** @param array<string, int> $last */
    private function create(StixObject $object, Principal $author, array &$last): ReferenceItem
    {
        $kind = $object->kind;
        $last[$kind->value] ??= $this->items->lastNumber($kind);
        $last[$kind->value]++;

        return ReferenceItem::query()->create([
            'kind' => $kind,
            'code' => $kind->format($last[$kind->value]),
            'natural_key' => $object->naturalKey,
            'external_id' => $object->externalId,
            'stix_id' => $object->stixId,
            'name' => $object->name,
            'description' => $object->description,
            'details' => $object->attributes,
            'author_id' => $author->id,
        ]);
    }

    private function update(ReferenceItem $item, StixObject $object, Principal $author): bool
    {
        $changes = array_filter([
            'name' => $object->name !== '' && $object->name !== $item->name ? $object->name : null,
            'description' => $object->description !== '' && $object->description !== $item->description ? $object->description : null,
            'stix_id' => $object->stixId !== $item->stix_id ? $object->stixId : null,
            'external_id' => $item->external_id === null && $object->externalId !== null ? $object->externalId : null,
        ], static fn (?string $value): bool => $value !== null);
        $incoming = $object->attributes;
        if ($object->kind === RefKind::Vulnerability) {
            // An absent property must not wipe a key NVD owns (KEV omits them); other keys and kinds can still clear.
            $incoming = array_filter($incoming, static fn (mixed $v, string|int $k): bool => ($v !== null && $v !== '') || ! in_array($k, NvdVulnerabilities::KEYS, true), ARRAY_FILTER_USE_BOTH);
        }
        $details = [...$item->details, ...$incoming];
        if (! ReferenceAttributes::same($details, $item->details)) {
            $changes['details'] = $details;
        }
        if ($changes === []) {
            return false;
        }
        $item->change($item->version, $changes, $author);

        return true;
    }

    /** @param array<string, ReferenceItem> $byStix */
    private function relate(StixBundle $bundle, array $byStix, Principal $author): int
    {
        $missing = [];
        foreach ($bundle->relationships as $r) {
            foreach ([$r['source'], $r['target']] as $ref) {
                if (! isset($byStix[$ref])) {
                    $missing[$ref] = true;
                }
            }
        }
        foreach (array_chunk(array_keys($missing), self::CHUNK) as $refs) {
            foreach (ReferenceItem::query()->whereIn('stix_id', $refs)->get() as $item) {
                if ($item->stix_id !== null) {
                    $byStix[$item->stix_id] = $item;
                }
            }
        }

        $wanted = [];
        foreach ($bundle->relationships as $r) {
            $source = $byStix[$r['source']] ?? null;
            $target = $byStix[$r['target']] ?? null;
            if ($source === null || $target === null) {
                continue;
            }
            // STIX states attribution from the Intrusion Set; ours reads Threat Actor attributed-to Intrusion Set.
            if ($r['type'] === RelationType::AttributedTo && $source->kind === RefKind::IntrusionSet) {
                [$source, $target] = [$target, $source];
            }
            if ($r['type']->allows($source->kind, $target->kind)) {
                $wanted[$r['type']->value.'|'.$source->id.'|'.$target->id] = [$r['type'], $source, $target, $r['id']];
            }
        }

        $made = 0;
        foreach (array_chunk($wanted, self::CHUNK, true) as $chunk) {
            $sources = array_values(array_unique(array_map(static fn (array $w): string => $w[1]->id, $chunk)));
            $have = [];
            foreach (ReferenceRelation::query()->whereIn('source_id', $sources)->get() as $relation) {
                $have[$relation->type->value.'|'.$relation->source_id.'|'.$relation->target_id] = true;
            }
            foreach ($chunk as $key => [$type, $source, $target, $stixId]) {
                if (! isset($have[$key])) {
                    ReferenceRelation::query()->create([
                        'type' => $type, 'source_id' => $source->id, 'target_id' => $target->id,
                        'stix_id' => $stixId, 'author_id' => $author->id,
                    ]);
                    $made++;
                }
            }
        }

        return $made;
    }
}
