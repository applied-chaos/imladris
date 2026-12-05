<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Accounts\AvatarChoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateAccountRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // null clears the chosen name; the middleware turns a blank string into null, so it clears too.
            'preferred_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'avatar_choice' => ['sometimes', Rule::enum(AvatarChoice::class)],
        ];
    }
}
