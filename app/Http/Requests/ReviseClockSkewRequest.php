<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReviseClockSkewRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => Version::rule(),
            'offset_seconds' => ['sometimes', 'integer', 'not_in:0', 'between:-2147483648,2147483647'],
            'valid_from' => ['sometimes', 'date'],
            'valid_until' => ['sometimes', 'date'],
            'rationale' => ['sometimes', 'string', 'max:2000'],
        ];
    }
}
