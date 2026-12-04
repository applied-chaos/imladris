<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\CustodyAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordCustodyRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in([CustodyAction::Transferred->value, CustodyAction::Exported->value])],
            'detail' => ['required', 'string', 'max:2000'],
            'sha256' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ];
    }
}
