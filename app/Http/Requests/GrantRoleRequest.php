<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Incidents\CapabilityMatrix;
use App\Incidents\Role;
use App\Models\Principal;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GrantRoleRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'principal' => ['required', 'string', $this->known(...)],
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }

    public function role(): Role
    {
        return Role::from($this->string('role')->toString());
    }

    public function principal(): Principal
    {
        return Principal::query()->where('username', $this->string('principal')->toString())->firstOrFail();
    }

    private function known(string $attribute, mixed $value, Closure $fail): void
    {
        $grantee = Principal::query()->where('username', is_string($value) ? $value : '')->first();
        if ($grantee === null) {
            $fail('No one with that username has signed in.');

            return;
        }

        $role = Role::tryFrom($this->string('role')->toString());
        if ($role !== null && $grantee->isAgent() && ! CapabilityMatrix::agentMayHold($role)) {
            $fail("An Agent cannot hold the {$role->value} Role.");
        }
    }
}
