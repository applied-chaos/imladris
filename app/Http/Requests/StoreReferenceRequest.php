<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ReferenceAttributes;
use App\ReferenceData\RefKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreReferenceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(RefKind::class)],
            'name' => ['required', 'string', 'max:255'],
            'external_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            ...ReferenceAttributes::rules(''),
        ];
    }
}
