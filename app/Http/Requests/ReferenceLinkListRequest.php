<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReferenceLinkListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'source' => ['sometimes', 'string', 'regex:/^([A-Z]{2}|EVT)-\d+$/'],
            'reference' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
