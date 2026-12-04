<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Findings\NewFindingCitation;
use Illuminate\Foundation\Http\FormRequest;

final class StoreFindingRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'statement' => ['required', 'string', 'max:300'],
            'narrative' => ['nullable', 'string', 'max:20000'],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'citations' => ['sometimes', 'array', 'max:200'],
            'citations.*' => ['array'],
            ...NewFindingCitation::rules('citations.*.'),
        ];
    }

    public function statement(): string
    {
        return $this->string('statement')->toString();
    }

    public function narrative(): string
    {
        return $this->string('narrative')->toString();
    }

    public function confidence(): ?int
    {
        return $this->filled('confidence') ? $this->integer('confidence') : null;
    }

    /** @return list<NewFindingCitation> */
    public function citations(): array
    {
        $given = $this->validated('citations') ?? [];
        assert(is_array($given));

        return array_values(array_map(static fn (mixed $c): NewFindingCitation => NewFindingCitation::fromInput(is_array($c) ? $c : []), $given));
    }
}
