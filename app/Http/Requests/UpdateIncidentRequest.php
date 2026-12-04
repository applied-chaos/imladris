<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Pap;
use App\Records\Tlp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateIncidentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'string', 'max:200'],
            'summary' => ['sometimes', 'string', 'max:10000'],
            'default_tlp' => ['sometimes', Rule::enum(Tlp::class)],
            'default_pap' => ['sometimes', Rule::enum(Pap::class)],
        ];
    }
}
