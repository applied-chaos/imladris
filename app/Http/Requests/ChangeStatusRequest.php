<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Incidents\IncidentStatus;
use App\Retention\RetentionYears;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChangeStatusRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(IncidentStatus::class)],
            'version' => Version::rule(),
            'retention_years' => ['nullable', 'prohibited_unless:status,closed', Rule::enum(RetentionYears::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
