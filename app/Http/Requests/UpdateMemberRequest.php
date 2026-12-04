<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Incidents\Role;
use App\Records\Pap;
use App\Records\Tlp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMemberRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'role' => ['sometimes', Rule::enum(Role::class)],
            'tlp' => ['sometimes', 'nullable', Rule::enum(Tlp::class)],
            'pap' => ['sometimes', 'nullable', Rule::enum(Pap::class)],
        ];
    }
}
