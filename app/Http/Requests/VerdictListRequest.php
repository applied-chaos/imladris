<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Observations\VerdictValue;
use App\Records\ReviewState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VerdictListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'string', 'max:500'],
            'observation' => ['sometimes', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'verdict' => ['sometimes', Rule::enum(VerdictValue::class)],
            'review_state' => ['sometimes', Rule::enum(ReviewState::class)],
        ];
    }
}
