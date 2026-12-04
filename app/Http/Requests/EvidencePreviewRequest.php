<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class EvidencePreviewRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'start' => ['sometimes', 'integer', 'min:1'],
            'count' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
