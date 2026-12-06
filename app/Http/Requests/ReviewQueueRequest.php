<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Review\ReviewKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewQueueRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::enum(ReviewKind::class)],
            'agent' => ['sometimes', 'string'],
            'filter' => ['sometimes', 'string', 'max:500'],
            'import' => ['sometimes', 'string', 'regex:/^IM-\d+$/'],
        ];
    }
}
