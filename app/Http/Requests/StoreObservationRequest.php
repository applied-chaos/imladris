<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Observations\Kind;
use App\Observations\ObservationFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreObservationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['kind' => ['required', Rule::enum(Kind::class)], ...ObservationFields::rules(), 'category' => ['sometimes', 'nullable', 'string', 'max:50']];
    }

    public function kind(): Kind
    {
        $kind = $this->enum('kind', Kind::class);
        assert($kind instanceof Kind);

        return $kind;
    }

    /** @return array<string, mixed> */
    public function observationAttributes(): array
    {
        $attributes = [];
        foreach ($this->safe()->except('kind') as $field => $value) {
            $attributes[(string) $field] = $value;
        }

        return $attributes;
    }
}
