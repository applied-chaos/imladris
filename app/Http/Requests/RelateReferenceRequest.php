<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\RelationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RelateReferenceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(RelationType::class)],
            'target' => ['required', 'string', 'regex:'.ReferenceRef::PATTERN],
        ];
    }
}
