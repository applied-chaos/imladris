<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RetractObservationRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            'replaced_by' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    public function replacedBy(): ?string
    {
        return $this->filled('replaced_by') ? $this->string('replaced_by')->toString() : null;
    }
}
