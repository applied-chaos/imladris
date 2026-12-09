<?php

declare(strict_types=1);

namespace App\References;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * For a model whose table has `ReferenceColumn::add()` and a UUIDv7 key (`HasUuids`). Route binding (`{incident}`) and
 * `findByIdOrReference()` accept the UUID or the reference (`INC-1`); a reference of another type never matches.
 *
 * @mixin Model
 *
 * @property int $reference_number
 * @property-read string $reference
 */
trait HasDisplayReference
{
    abstract public static function referenceType(): ReferenceType;

    public static function bootHasDisplayReference(): void
    {
        static::created(static function (Model $model): void {
            $number = $model->newQuery()->whereKey($model->getKey())->value('reference_number');
            $model->setAttribute('reference_number', $number);
            $model->syncOriginalAttribute('reference_number');
        });
    }

    public function getReferenceAttribute(): string
    {
        return new Reference(static::referenceType(), (int) $this->reference_number)->__toString();
    }

    /** @param  Builder<static>  $query */
    public function scopeWhereIdOrReference(Builder $query, string $value): void
    {
        if (Str::isUuid($value)) {
            $query->whereKey($value);

            return;
        }
        $reference = Reference::parse($value);
        if ($reference === null || $reference->type !== static::referenceType()) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where('reference_number', $reference->number);
    }

    public static function findByIdOrReference(string $value): ?static
    {
        return static::query()->whereIdOrReference($value)->first();
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        assert(is_string($value) || is_int($value));

        return static::query()->whereIdOrReference((string) $value)->first();
    }
}
