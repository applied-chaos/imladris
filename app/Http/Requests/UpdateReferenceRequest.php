<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ReferenceAttributes;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateReferenceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            ...ReferenceAttributes::rules(''),
        ];
    }
}
