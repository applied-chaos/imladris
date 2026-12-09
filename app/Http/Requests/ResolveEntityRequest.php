<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\IdentifierNamespace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

final class ResolveEntityRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'namespace' => ['required', Rule::enum(IdentifierNamespace::class)],
            'value' => ['required', 'string', 'max:255'],
            'at' => ['nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->namespace()->normalise($this->string('value')->toString()) === null) {
                $validator->errors()->add('value', "Not a valid {$this->namespace()->value}.");
            }
        });
    }

    public function namespace(): IdentifierNamespace
    {
        return IdentifierNamespace::from($this->string('namespace')->toString());
    }

    public function value(): string
    {
        return (string) $this->namespace()->normalise($this->string('value')->toString());
    }

    /** The time the identifier is looked up at; now when omitted, and an offset-free time is UTC. */
    public function at(): CarbonImmutable
    {
        $at = $this->input('at');

        return is_string($at) && $at !== '' ? CarbonImmutable::parse($at, 'UTC') : Date::now()->toImmutable();
    }
}
