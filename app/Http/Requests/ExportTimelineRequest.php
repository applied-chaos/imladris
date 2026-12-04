<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Tlp;
use App\Timeline\Columns;
use App\Timeline\Export\ExportOptions;
use App\Timeline\ExportFormat;
use App\Timeline\TimelineFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ExportTimelineRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::enum(ExportFormat::class)],
            'filters' => ['sometimes', 'array'],
            ...TimelineFilter::rules('filters.'),
            'columns' => ['sometimes', 'array'],
            'columns.*' => ['string'],
            'include_original' => ['sometimes', 'boolean'],
            'include_citations' => ['sometimes', 'boolean'],
            'include_proposed' => ['sometimes', 'boolean'],
            'ceiling' => ['sometimes', Rule::enum(Tlp::class)],
        ];
    }

    public function exportFormat(): ExportFormat
    {
        return ExportFormat::from($this->string('format')->toString());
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

    public function options(): ExportOptions
    {
        return ExportOptions::fromArray($this->safe()->only(['include_original', 'include_citations', 'include_proposed', 'ceiling']));
    }
}
