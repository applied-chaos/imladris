<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Agents\AgentScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IssueAgentTokenRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', Rule::enum(AgentScope::class)],
        ];
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }

    /** @return list<AgentScope> */
    public function scopes(): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $scope): AgentScope => AgentScope::from(is_string($scope) ? $scope : ''),
            (array) $this->input('scopes'),
        ), SORT_REGULAR));
    }
}
