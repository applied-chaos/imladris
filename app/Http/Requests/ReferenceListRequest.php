<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\RefKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReferenceListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::enum(RefKind::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'offset' => ['sometimes', 'integer', 'min:0'],
            'cvss_min' => ['sometimes', 'numeric', 'between:0,10'],
            'cvss_max' => ['sometimes', 'numeric', 'between:0,10'],
            'kev' => ['sometimes', 'in:true,false,1,0'],
            'vuln_status' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
