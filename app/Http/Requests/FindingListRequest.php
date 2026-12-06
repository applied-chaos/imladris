<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Findings\SupportFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FindingListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'support' => ['sometimes', Rule::enum(SupportFilter::class)],
            'filter' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
