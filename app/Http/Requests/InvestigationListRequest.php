<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\InvestigationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InvestigationListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['status' => ['sometimes', Rule::enum(InvestigationStatus::class)]];
    }

    public function status(): ?InvestigationStatus
    {
        return $this->filled('status') ? InvestigationStatus::from($this->string('status')->toString()) : null;
    }
}
