<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Observations\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ObservationListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::enum(Kind::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
