<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\ActionPurpose;
use App\Actions\ActionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActionListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(ActionStatus::class)],
            'purpose' => ['sometimes', Rule::enum(ActionPurpose::class)],
            'entity' => ['sometimes', 'string'],
        ];
    }

    public function status(): ?ActionStatus
    {
        return $this->filled('status') ? ActionStatus::from($this->string('status')->toString()) : null;
    }

    public function purpose(): ?ActionPurpose
    {
        return $this->filled('purpose') ? ActionPurpose::from($this->string('purpose')->toString()) : null;
    }

    /** The Entity reference to filter by, if one was given. */
    public function entity(): ?string
    {
        return $this->filled('entity') ? $this->string('entity')->toString() : null;
    }
}
