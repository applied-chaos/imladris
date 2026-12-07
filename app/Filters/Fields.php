<?php

declare(strict_types=1);

namespace App\Filters;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Field shapes shared by lists: an enum column, an ordered enum, a UTC date column. */
final class Fields
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public static function enum(string $name, string $enum, string $column): FilterField
    {
        return new FilterField(
            $name,
            static fn (string $v): ?BackedEnum => $enum::tryFrom(strtolower($v)),
            static function (Builder $q, Comparator $c, mixed $value) use ($column): void {
                assert($value instanceof BackedEnum);
                $q->where($column, $value->value);
            },
            values: array_map(static fn (BackedEnum $case): string => (string) $case->value, $enum::cases()),
        );
    }

    /**
     * An enum with a loosest-to-strictest order, compared as `tlp:>=amber`. `expression` is the SQL that gives the
     * stored (possibly inherited) value.
     *
     * @param  list<BackedEnum>  $cases  loosest first
     */
    public static function ranked(string $name, array $cases, string $expression): FilterField
    {
        return new FilterField(
            $name,
            static function (string $v) use ($cases): ?int {
                $wanted = preg_replace('/[\s_-]+/', '+', strtolower($v));
                foreach ($cases as $rank => $case) {
                    if (strtolower((string) $case->value) === $wanted) {
                        return $rank;
                    }
                }

                return null;
            },
            static function (Builder $q, Comparator $c, mixed $rank) use ($cases, $expression): void {
                assert(is_int($rank));
                $keep = array_filter(array_keys($cases), static fn (int $r): bool => match ($c) {
                    Comparator::Gte => $r >= $rank,
                    Comparator::Lte => $r <= $rank,
                    Comparator::Gt => $r > $rank,
                    Comparator::Lt => $r < $rank,
                    default => $r === $rank,
                });
                $values = array_map(static fn (int $r): string => (string) $cases[$r]->value, array_values($keep));
                if ($values === []) {
                    $q->whereRaw('false');

                    return;
                }
                $marks = implode(',', array_fill(0, count($values), '?'));
                /** @var literal-string $sql the expression is the list's own SQL, never input */
                $sql = "{$expression} in ({$marks})";
                $q->whereRaw($sql, $values);
            },
            [Comparator::Gte, Comparator::Lte, Comparator::Gt, Comparator::Lt],
            array_map(static fn (BackedEnum $case): string => strtolower((string) $case->value), $cases),
            '>=amber',
        );
    }

    public static function integer(string $name, string $column): FilterField
    {
        return new FilterField(
            $name,
            static fn (string $v): ?int => preg_match('/^\d{1,9}$/', $v) === 1 ? (int) $v : null,
            static function (Builder $q, Comparator $c, mixed $n, mixed $upper) use ($column): void {
                assert(is_int($n));
                match ($c) {
                    Comparator::Gte => $q->where($column, '>=', $n),
                    Comparator::Gt => $q->where($column, '>', $n),
                    Comparator::Lte => $q->where($column, '<=', $n),
                    Comparator::Lt => $q->where($column, '<', $n),
                    Comparator::Eq => $q->where($column, $n),
                    Comparator::Range => $q->where($column, '>=', $n)->where($column, '<=', $upper),
                };
            },
            [Comparator::Gte, Comparator::Lte, Comparator::Gt, Comparator::Lt, Comparator::Range],
            hint: '>=60 or 20..80',
        );
    }

    public static function date(string $name, string $column): FilterField
    {
        return new FilterField(
            $name,
            self::parseDay(...),
            static function (Builder $q, Comparator $c, mixed $day, mixed $upper) use ($column): void {
                self::inDays($q, $column, $c, $day, $upper);
            },
            self::DATE_COMPARATORS,
            hint: self::DAY_HINT,
        );
    }

    public const string DAY_HINT = '2026-01-31, >=2026-01-01 or 2026-01-01..2026-01-31';

    public const array YES_NO = ['yes', 'no'];

    public const array DATE_COMPARATORS = [Comparator::Gte, Comparator::Lte, Comparator::Gt, Comparator::Lt, Comparator::Range];

    public static function parseDay(string $v): ?CarbonImmutable
    {
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $v, 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }
        $errors = CarbonImmutable::getLastErrors();

        return $day === null || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ? null : $day;
    }

    /**
     * Constrains a timestamp column or SQL expression to UTC days by the term's comparator.
     *
     * @param  Builder<covariant Model>  $q
     */
    public static function inDays(Builder $q, string|Expression $column, Comparator $c, mixed $day, mixed $upper): void
    {
        assert($day instanceof CarbonImmutable);
        $stamp = static fn (CarbonImmutable $d): string => $d->format('Y-m-d H:i:s');
        $next = $day->addDay();
        match ($c) {
            Comparator::Gte => $q->where($column, '>=', $stamp($day)),
            Comparator::Gt => $q->where($column, '>=', $stamp($next)),
            Comparator::Lte => $q->where($column, '<', $stamp($next)),
            Comparator::Lt => $q->where($column, '<', $stamp($day)),
            Comparator::Eq => $q->where($column, '>=', $stamp($day))->where($column, '<', $stamp($next)),
            Comparator::Range => self::within($q, $column, $day, $upper, $stamp),
        };
    }

    /**
     * @param  Builder<covariant Model>  $q
     * @param  callable(CarbonImmutable): string  $stamp
     */
    private static function within(Builder $q, string|Expression $column, CarbonImmutable $low, mixed $high, callable $stamp): void
    {
        assert($high instanceof CarbonImmutable);
        $q->where($column, '>=', $stamp($low))->where($column, '<', $stamp($high->addDay()));
    }
}
