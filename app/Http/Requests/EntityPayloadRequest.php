<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\EntityInput;
use App\Entities\EntityPayload;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** A request body that is one Entity's full content plus the reason for recording it. */
abstract class EntityPayloadRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...EntityInput::rules(), 'reason' => $this->reasonRules()];
    }

    /** @return list<string> */
    abstract protected function reasonRules(): array;

    public function withValidator(Validator $validator): void
    {
        EntityInput::check($validator);
    }

    public function payload(): EntityPayload
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return EntityInput::payload($validated);
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }
}
