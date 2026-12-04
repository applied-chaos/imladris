<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Incidents\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddMemberRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }
}
