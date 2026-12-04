<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Auth\Allowlist\AllowlistEntry;
use App\Auth\Allowlist\AllowlistKind;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddAllowlistEntryRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $email = $this->input('kind') === AllowlistKind::Email->value;

        return [
            'kind' => ['required', Rule::enum(AllowlistKind::class)],
            // A username on one provider; leave it out for the primary provider. Never with an email.
            'provider' => $email ? ['prohibited'] : ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/i'],
            'value' => [
                'required', 'string', 'max:255',
                ...($email ? ['email'] : ['regex:/^[^\s:]+$/']),
                $this->unique(...),
            ],
            'is_admin' => ['sometimes', 'boolean'],
        ];
    }

    public function kind(): AllowlistKind
    {
        return AllowlistKind::from($this->string('kind')->toString());
    }

    public function provider(): ?string
    {
        $provider = $this->input('provider');

        return is_string($provider) && $provider !== '' ? mb_strtolower($provider) : null;
    }

    public function value(): string
    {
        return mb_strtolower(trim($this->string('value')->toString()));
    }

    private function unique(string $attribute, mixed $value, Closure $fail): void
    {
        if (AllowlistKind::tryFrom($this->string('kind')->toString()) === null) {
            return;
        }
        $exists = AllowlistEntry::query()
            ->where('kind', $this->kind())
            ->where('provider', $this->provider())
            ->where('value', $this->value())
            ->exists();
        if ($exists) {
            $fail('That entry is already on the allowlist.');
        }
    }
}
