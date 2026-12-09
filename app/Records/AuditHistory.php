<?php

declare(strict_types=1);

namespace App\Records;

use App\References\HasDisplayReference;
use App\Support\Scalar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Rebuilds Records as they stood at an instant from their audit rows, for as-of views of rows that keep only their latest state. */
final class AuditHistory
{
    /**
     * Each Record whose `$column` is `$value` as its last audit row at or before `$asOf` left it: `live` ones in id order, `removed` ones
     * (tombstoned by then) newest removal first. Relations are not loaded.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return array{live: list<TModel>, removed: list<TModel>}
     */
    public static function rebuild(string $model, AuditEntity $entity, string $column, string $value, CarbonImmutable $asOf): array
    {
        $rows = DB::table('audit_log')->where('entity_type', $entity->value)->where('occurred_at', '<=', $asOf)
            ->whereRaw('coalesce(after->>?, before->>?) = ?', [$column, $column, $value])->orderBy('sequence')->get();
        $last = [];
        foreach ($rows as $row) {
            $last[Scalar::string($row->entity_id)] = $row->after;
        }

        $numbers = [];
        if ($last !== [] && in_array(HasDisplayReference::class, class_uses_recursive($model), true)) {
            $numbers = DB::table((new $model)->getTable())->whereIn('id', array_keys($last))->pluck('reference_number', 'id')->all();
        }

        $live = [];
        $removed = [];
        foreach ($last as $id => $after) {
            $attributes = is_string($after) ? json_decode($after, true, flags: JSON_THROW_ON_ERROR) : null;
            if (! is_array($attributes)) {
                continue;
            }
            isset($numbers[$id]) && $attributes['reference_number'] = $numbers[$id];
            $record = new $model;
            $record->setRawAttributes($attributes, true);
            $record->exists = true;
            ($attributes['deleted_at'] ?? null) === null ? $live[$id] = $record : $removed[] = $record;
        }
        ksort($live);
        usort($removed, static fn (Model $a, Model $b): int => strcmp(Scalar::string($b->getAttribute('deleted_at')), Scalar::string($a->getAttribute('deleted_at'))));

        return ['live' => array_values($live), 'removed' => $removed];
    }
}
