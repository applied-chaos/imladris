<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\Indicators\IndicatorRelation;
use App\Indicators\IndicatorType;
use App\Indicators\NewIndicator;
use App\Indicators\PatternType;
use App\Indicators\Tactic;
use App\Timeline\Rules\AwareTimestamp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreIndicatorRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'pattern_type' => ['required', Rule::enum(PatternType::class)],
            'pattern' => ['required', 'string'],
            'pattern_version' => ['nullable', 'string', 'max:20'],
            'valid_from' => ['nullable', new AwareTimestamp],
            'valid_until' => ['nullable', new AwareTimestamp],
            'indicator_types' => ['sometimes', 'array', 'max:20'],
            'indicator_types.*' => [Rule::enum(IndicatorType::class)],
            'kill_chain_phases' => ['sometimes', 'array', 'max:20'],
            'kill_chain_phases.*' => [Rule::enum(Tactic::class)],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'links' => ['sometimes', 'array', 'max:200'],
            'links.*' => ['array'],
            'links.*.relation' => ['required', Rule::enum(IndicatorRelation::class)],
            'links.*.code' => ['required', 'string', 'max:64'],
            'citations' => ['sometimes', 'array', 'max:200'],
            'citations.*' => ['array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function indicator(): NewIndicator
    {
        return NewIndicator::fromInput($this->validated());
    }
}
