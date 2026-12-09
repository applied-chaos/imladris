<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Timeline\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateAgentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'regex:/^[a-z][a-z0-9._-]{1,63}$/', 'unique:principals,username'],
            'display_name' => ['required', 'string', 'max:100'],
            'default_track' => ['sometimes', 'nullable', Rule::enum(Track::class)],
        ];
    }

    public function username(): string
    {
        return $this->string('username')->toString();
    }

    public function defaultTrack(): ?Track
    {
        return Track::tryFrom($this->string('default_track')->toString());
    }

    public function displayName(): string
    {
        return trim($this->string('display_name')->toString());
    }
}
