<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\ReferenceData\LinkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreReferenceLinkRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(LinkType::class)],
            'source' => ['required', 'string', 'regex:/^([A-Z]{2}|EVT)-\d+$/'],
            'reference' => ['required', 'string', 'max:64'],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'citations' => ['sometimes', 'array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function type(): LinkType
    {
        $type = $this->enum('type', LinkType::class);
        assert($type instanceof LinkType);

        return $type;
    }

    /** @return list<NewCitation> */
    public function citations(): array
    {
        $items = $this->validated('citations') ?? [];

        return is_array($items) ? array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $items)) : [];
    }
}
