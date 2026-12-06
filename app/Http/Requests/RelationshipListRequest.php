<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RelationshipListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'observation' => ['sometimes', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'filter' => ['sometimes', 'string', 'max:500'],
        ];
    }
}
