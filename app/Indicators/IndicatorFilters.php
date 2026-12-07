<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Filters\CommonFields;
use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Tags\Taggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class IndicatorFilters
{
    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            ...CommonFields::for(Taggable::Indicator, 'indicators'),
            Fields::enum('pattern_type', PatternType::class, 'indicators.pattern_type'),
            self::valid(),
        ], ['indicators.code', 'indicators.name', 'indicators.pattern']);
    }

    /**
     * Expired is a `valid_until` in the past, the same rule as `Indicator::expired()`.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function expired(Builder $query, bool $expired): Builder
    {
        return $expired
            ? $query->whereNotNull('indicators.valid_until')->where('indicators.valid_until', '<=', now())
            : $query->where(static fn (Builder $q) => $q->whereNull('indicators.valid_until')->orWhere('indicators.valid_until', '>', now()));
    }

    private static function valid(): FilterField
    {
        return new FilterField(
            'valid',
            static fn (string $v): ?Validity => Validity::tryFrom(strtolower($v)),
            static function (Builder $q, mixed $c, mixed $value): void {
                assert($value instanceof Validity);
                self::expired($q, $value === Validity::Expired);
            },
            values: array_map(static fn (Validity $v): string => $v->value, Validity::cases()),
        );
    }
}
