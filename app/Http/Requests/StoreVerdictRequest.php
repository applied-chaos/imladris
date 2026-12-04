<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\Observations\VerdictValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreVerdictRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'verdict' => ['required', 'string', Rule::enum(VerdictValue::class)],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'citations' => ['required', 'array', 'min:1'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function value(): VerdictValue
    {
        $value = $this->enum('verdict', VerdictValue::class);
        assert($value instanceof VerdictValue);

        return $value;
    }

    /** @return list<NewCitation> */
    public function citations(): array
    {
        $items = $this->validated('citations');

        return is_array($items) ? array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $items)) : [];
    }
}
