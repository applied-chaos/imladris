<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Pap;
use App\Records\Tlp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMarkingsRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'tlp' => ['required_without:pap', Rule::enum(Tlp::class)],
            'pap' => ['required_without:tlp', Rule::enum(Pap::class)],
        ];
    }
}
