<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IssueAgentTokenRequest extends FormRequest
{
    public const int MAX_DAYS = 90;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'agent' => ['required', 'string', 'max:64', 'regex:/^agent:[a-z0-9][a-z0-9-]*$/'],
            'expires_at' => ['required', 'date', 'after:now', 'before_or_equal:+'.self::MAX_DAYS.' days'],
        ];
    }
}
