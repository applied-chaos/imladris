<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReviewReasonRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['reason' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }

    public function reason(): string
    {
        $reason = $this->validated('reason');

        return is_string($reason) ? trim($reason) : '';
    }
}
