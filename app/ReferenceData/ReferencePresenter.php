<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Data\ReferenceDetailData;
use App\Data\ReferenceHistoryData;
use App\Data\ReferenceItemData;
use App\Data\ReferenceRelatedData;
use App\Records\AuditEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ReferencePresenter
{
    /**
     * @param  Collection<int, ReferenceItem>|list<ReferenceItem>  $items
     * @return list<ReferenceItemData>
     */
    public function items(Collection|array $items): array
    {
        $items = $items instanceof Collection ? $items : new Collection($items);
        $uses = ReferenceRelation::query()->where('type', RelationType::Uses)
            ->whereIn('target_id', ReferenceItem::query()->where('kind', RefKind::AttackPattern)->select('id'))
            ->whereIn('source_id', $items->pluck('id'))
            ->selectRaw('source_id, count(*) as n')->groupBy('source_id')->pluck('n', 'source_id');

        return array_values($items->map(static function (ReferenceItem $item) use ($uses): ReferenceItemData {
            $n = $uses->get($item->id);

            return ReferenceItemData::fromItem($item, is_numeric($n) ? (int) $n : 0);
        })->all());
    }

    public function item(ReferenceItem $item): ReferenceItemData
    {
        return $this->items([$item])[0];
    }

    public function detail(ReferenceItem $item): ReferenceDetailData
    {
        return ReferenceDetailData::withRelations(
            $this->item($item),
            $this->related(ReferenceRelation::query()->where('type', RelationType::Uses)->where('source_id', $item->id), 'target'),
            $this->related(ReferenceRelation::query()->where('type', RelationType::Uses)->where('target_id', $item->id), 'source'),
            $this->related(ReferenceRelation::query()->where('type', RelationType::AttributedTo)->where('source_id', $item->id), 'target'),
            $this->history($item),
        );
    }

    /**
     * @param  Builder<ReferenceRelation>  $relations
     * @return list<ReferenceRelatedData>
     */
    private function related($relations, string $side): array
    {
        $items = $relations->with($side)->get()->map(static fn (ReferenceRelation $r): ReferenceItem => $side === 'source' ? $r->source : $r->target);

        return array_values($items->sortBy('natural_key')->map(static fn (ReferenceItem $i): ReferenceRelatedData => ReferenceRelatedData::fromItem($i))->all());
    }

    /** @return list<ReferenceHistoryData> */
    private function history(ReferenceItem $item): array
    {
        /** @var Collection<int, AuditEntry> $entries */
        $entries = AuditEntry::query()->with('author')->where('entity_id', $item->id)->orderByDesc('sequence')->get();

        return array_values($entries->map(static function (AuditEntry $entry) use ($item): ReferenceHistoryData {
            $text = match (true) {
                $entry->action === 'created' => "created {$item->code}",
                $entry->action === 'updated' && $entry->before !== null && $entry->after !== null => self::changed($entry->before, $entry->after),
                default => $entry->action,
            };

            return new ReferenceHistoryData($entry->occurred_at->toIso8601String(), $entry->author->username, $text);
        })->all());
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private static function changed(array $before, array $after): string
    {
        $fields = [];
        foreach ($after as $column => $value) {
            if (! in_array($column, ['version', 'updated_at', 'author_id'], true) && ($before[$column] ?? null) !== $value) {
                $fields[] = $column === 'details' ? 'attributes' : $column;
            }
        }

        return $fields === [] ? 'saved' : 'changed '.implode(', ', $fields);
    }
}
