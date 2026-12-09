<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateAgentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'regex:/^[a-z][a-z0-9._-]{1,63}$/', 'unique:principals,username'],
            'display_name' => ['required', 'string', 'max:100'],
        ];
    }

    public function username(): string
    {
        return $this->string('username')->toString();
    }

    public function displayName(): string
    {
        return trim($this->string('display_name')->toString());
    }
}
