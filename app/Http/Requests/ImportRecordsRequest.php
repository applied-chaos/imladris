<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Imports\RecordType;
use App\Records\ReviewState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ImportRecordsRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::enum(RecordType::class)],
            'review_state' => ['sometimes', Rule::enum(ReviewState::class)],
            'warnings_only' => ['sometimes', 'in:0,1,true,false'],
            'warning' => ['sometimes', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'offset' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
