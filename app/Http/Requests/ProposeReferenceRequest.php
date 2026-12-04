<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ProposalAction;
use App\ReferenceData\ReferenceAttributes;
use App\ReferenceData\RefKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProposeReferenceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ProposalAction::class)],
            'reference' => ['required_if:action,edit', 'prohibited_if:action,create', 'string', 'regex:'.ReferenceRef::PATTERN],
            'create' => ['required_if:action,create', 'prohibited_if:action,edit', 'array'],
            'create.kind' => ['required_with:create', Rule::enum(RefKind::class)],
            'create.name' => ['required_with:create', 'string', 'max:255'],
            'create.external_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'create.description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            ...ReferenceAttributes::rules('create.'),
            'edit' => ['required_if:action,edit', 'prohibited_if:action,create', 'array'],
            'edit.name' => ['sometimes', 'string', 'max:255'],
            'edit.description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            ...ReferenceAttributes::rules('edit.'),
        ];
    }
}
