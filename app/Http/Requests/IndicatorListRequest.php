<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Indicators\PatternType;
use App\Indicators\Validity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndicatorListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['pattern_type' => ['sometimes', Rule::enum(PatternType::class)], 'valid' => ['sometimes', Rule::enum(Validity::class)], 'filter' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }
}
