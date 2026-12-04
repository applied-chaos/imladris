<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Retention\RetentionYears;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChangeRetentionRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'years' => ['required', Rule::enum(RetentionYears::class)],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
