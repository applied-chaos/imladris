<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BulkAcceptRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'codes' => ['required', 'array', 'min:1', 'max:200'],
            'codes.*' => ['required', 'string', 'regex:/^[A-Z]+-\d+$/'],
        ];
    }

    /** @return list<string> */
    public function codes(): array
    {
        $codes = $this->validated('codes');

        return is_array($codes) ? array_values(array_filter($codes, is_string(...))) : [];
    }
}
