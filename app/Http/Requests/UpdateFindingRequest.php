<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateFindingRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'statement' => ['sometimes', 'required', 'string', 'max:300'],
            'narrative' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'confidence' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * Only the fields sent; `confidence: null` clears it and `narrative: null` empties it.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = [];
        foreach ($this->safe()->only(['statement', 'narrative', 'confidence']) as $field => $value) {
            $changes[(string) $field] = $field === 'narrative' ? (is_string($value) ? $value : '') : $value;
        }

        return $changes;
    }
}
