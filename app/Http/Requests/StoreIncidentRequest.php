<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Incidents\Role;
use App\Records\Pap;
use App\Records\Tlp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreIncidentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:10000'],
            'default_tlp' => ['nullable', Rule::enum(Tlp::class)],
            'default_pap' => ['nullable', Rule::enum(Pap::class)],
            'members' => ['nullable', 'array'],
            'members.*.username' => ['required', 'string'],
            'members.*.role' => ['required', Rule::enum(Role::class)],
        ];
    }
}
