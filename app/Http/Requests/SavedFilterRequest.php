<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Timeline\Columns;
use App\Timeline\TimelineFilter;
use Illuminate\Foundation\Http\FormRequest;

final class SavedFilterRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'version' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'filters' => ['sometimes', 'array'],
            ...TimelineFilter::rules('filters.'),
            'columns' => ['sometimes', 'array'],
            'columns.*' => ['string'],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function filter(): TimelineFilter
    {
        $filters = $this->validated('filters');

        return TimelineFilter::fromInput(is_array($filters) ? $filters : []);
    }

    /** @return list<string> Time first */
    public function columns(): array
    {
        $given = $this->validated('columns');

        return Columns::normalise(is_array($given) ? array_values(array_filter($given, is_string(...))) : null);
    }
}
