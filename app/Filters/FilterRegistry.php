<?php

declare(strict_types=1);

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The fields one list understands and the columns its free text searches. A list type builds one (see
 * `Observations\ObservationFilters`); a new field is one more `FilterField` in that list, the grammar never changes.
 */
final readonly class FilterRegistry
{
    /** @var array<string, FilterField> */
    private array $fields;

    /**
     * @param  list<FilterField>  $fields
     * @param  list<string>  $textColumns  matched case-insensitively as substrings
     */
    public function __construct(array $fields, private array $textColumns)
    {
        $byName = [];
        foreach ($fields as $field) {
            $byName[$field->name] = $field;
        }
        $this->fields = $byName;
    }

    /** @return list<FilterField> */
    public function fields(): array
    {
        return array_values($this->fields);
    }

    /** @return list<string> */
    public function fieldNames(): array
    {
        return array_keys($this->fields);
    }

    /**
     * Parses and applies a filter string to the query, all in SQL.
     *
     * @param  Builder<covariant Model>  $query
     *
     * @throws FilterException when the grammar, a field name or a value is wrong; the query is untouched then
     */
    public function apply(Builder $query, string $filter): void
    {
        $parsed = FilterParser::parse($filter);
        $constraints = [];
        foreach ($parsed->terms as $term) {
            $field = $this->fields[$term->field] ?? throw FilterException::unknownField($term->field);
            $constraints[] = [$field->constraint($term), $term->negated];
        }
        foreach ($parsed->text as $phrase) {
            $this->text($query, $phrase);
        }
        foreach ($constraints as [$constraint, $negated]) {
            $negated ? $query->whereNot($constraint) : $query->where($constraint);
        }
    }

    /** @throws FilterException when the grammar, a field name or a value is wrong */
    public function check(string $filter): void
    {
        foreach (FilterParser::parse($filter)->terms as $term) {
            ($this->fields[$term->field] ?? throw FilterException::unknownField($term->field))->constraint($term);
        }
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    public function text(Builder $query, string $phrase): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($phrase)).'%';
        $query->where(function (Builder $w) use ($like): void {
            foreach ($this->textColumns as $column) {
                /** @var literal-string $sql column names come from the list's own registry, never from input */
                $sql = "lower({$column}) like ?";
                $w->orWhereRaw($sql, [$like]);
            }
        });
    }
}
