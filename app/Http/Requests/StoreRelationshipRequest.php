<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\Observations\RelationshipType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRelationshipRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(RelationshipType::class)->except(RelationshipType::DuplicateOf)],
            'source' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'target' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'start_time' => ['nullable', 'date'],
            'stop_time' => ['nullable', 'date', 'after_or_equal:start_time'],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'citations' => ['sometimes', 'array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    /** @return list<NewCitation> */
    public function citations(): array
    {
        $items = $this->validated('citations') ?? [];

        return is_array($items) ? array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $items)) : [];
    }
}
