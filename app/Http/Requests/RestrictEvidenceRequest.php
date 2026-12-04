<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RestrictEvidenceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'named_members' => ['required', 'array', 'min:1'],
            'named_members.*' => ['required', 'string'],
        ];
    }

    /** @return list<string> */
    public function namedMembers(): array
    {
        return array_values(array_unique(array_filter((array) $this->validated('named_members'), is_string(...))));
    }
}
