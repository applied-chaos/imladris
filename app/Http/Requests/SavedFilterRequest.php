<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Filters\FilterList;
use App\Timeline\Columns;
use App\Timeline\SavedFilter;
use App\Timeline\TimelineFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The `/timeline/filters` routes are fixed to the Timeline; `/filters` takes `list` on create and keeps it on replace. */
final class SavedFilterRequest extends FormRequest
{
    /** On a replace the list is the stored filter's; the route is already authorised, and the controller scopes the lookup to the Incident. */
    private function storedList(): ?FilterList
    {
        $id = $this->route('filter');

        return is_string($id) ? SavedFilter::query()->whereKey($id)->first()?->list : null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $common = [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'version' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
        if ($this->routeIs('api.timeline.filters.*')) {
            return [...$common, ...$this->timelineRules(), 'query' => ['prohibited']];
        }
        $list = $this->isMethod('PUT') ? $this->storedList() : FilterList::tryFrom($this->string('list')->toString());
        if ($this->isMethod('POST')) {
            $common['list'] = ['required', Rule::enum(FilterList::class)];
        }

        return match (true) {
            $list === null => $common,
            $list->usesGrammar() => [
                ...$common,
                'query' => ['required', 'string', 'min:1', 'max:2000'],
                'filters' => ['prohibited'],
                'columns' => ['sometimes', 'array'],
                'columns.*' => ['string', 'max:100'],
            ],
            default => [...$common, ...$this->timelineRules(), 'query' => ['prohibited']],
        };
    }

    public function list(): FilterList
    {
        if ($this->routeIs('api.timeline.filters.*')) {
            return FilterList::Timeline;
        }

        return $this->isMethod('PUT') ? ($this->storedList() ?? FilterList::Timeline) : FilterList::from($this->string('list')->toString());
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    /** Null for lists that save a grammar string. */
    public function filter(): ?TimelineFilter
    {
        if ($this->list()->usesGrammar()) {
            return null;
        }
        $filters = $this->validated('filters');

        return TimelineFilter::fromInput(is_array($filters) ? $filters : []);
    }

    public function grammar(): ?string
    {
        return $this->list()->usesGrammar() ? $this->string('query')->toString() : null;
    }

    /** @return list<string> Time first for the Timeline; as given for other lists */
    public function columns(): array
    {
        $given = $this->validated('columns');
        $given = is_array($given) ? array_values(array_filter($given, is_string(...))) : null;

        return $this->list()->usesGrammar() ? ($given ?? []) : Columns::normalise($given);
    }

    /** @return array<string, array<int, mixed>> */
    private function timelineRules(): array
    {
        return [
            'filters' => ['sometimes', 'array'],
            ...TimelineFilter::rules('filters.'),
            'columns' => ['sometimes', 'array'],
            'columns.*' => ['string'],
        ];
    }
}
