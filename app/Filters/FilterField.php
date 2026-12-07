<?php

declare(strict_types=1);

namespace App\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One filterable field of a list. `parse` turns a term's text into a typed value or null when it is not one;
 * `compile` adds the constraint for it to a query (negation is applied around it by the registry).
 *
 * @phpstan-type Parse Closure(string): mixed
 * @phpstan-type Compile Closure(Builder<Model>, Comparator, mixed, mixed): void
 */
final readonly class FilterField
{
    /**
     * @param  Parse  $parse
     * @param  Compile  $compile
     * @param  list<Comparator>  $comparators  what the field accepts besides plain equality
     * @param  list<string>  $values  the values a person can pick from, for autocomplete; empty when open-ended
     * @param  string  $hint  an example value, shown where `values` is empty
     */
    public function __construct(
        public string $name,
        private Closure $parse,
        private Closure $compile,
        public array $comparators = [],
        public array $values = [],
        public string $hint = '',
    ) {}

    /**
     * Validates the term and returns what to apply, so a bad term fails before any query is touched.
     *
     * @return Closure(Builder<covariant Model>): void
     *
     * @throws FilterException
     */
    public function constraint(Term $term): Closure
    {
        if ($term->comparator !== Comparator::Eq && ! in_array($term->comparator, $this->comparators, true)) {
            throw FilterException::badValue($this->name, $this->written($term));
        }
        $value = ($this->parse)($term->value);
        $upper = $term->upper === null ? null : ($this->parse)($term->upper);
        if ($value === null || ($term->upper !== null && $upper === null)) {
            throw FilterException::badValue($this->name, $this->written($term));
        }
        $compile = $this->compile;

        return static fn (Builder $q) => $compile($q, $term->comparator, $value, $upper);
    }

    private function written(Term $term): string
    {
        $prefix = match ($term->comparator) {
            Comparator::Gte => '>=',
            Comparator::Lte => '<=',
            Comparator::Gt => '>',
            Comparator::Lt => '<',
            Comparator::Eq, Comparator::Range => '',
        };

        return $prefix.$term->value.($term->upper === null ? '' : '..'.$term->upper);
    }
}
