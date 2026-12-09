<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\InvestigationLinkKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Linking an Agent Run (`agent_run`, its id or `RUN-n`), an Assertion or a coverage State Assertion (`assertion`, UUID or `AST-n`) to an Investigation. */
final class LinkInvestigationRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(InvestigationLinkKind::class)],
            'agent_run' => ['nullable', 'string', 'max:100'],
            'assertion' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function kind(): InvestigationLinkKind
    {
        return InvestigationLinkKind::from($this->string('kind')->toString());
    }

    /** What the kind's target field names, or null when it was left out. */
    public function target(): ?string
    {
        $value = $this->input($this->kind() === InvestigationLinkKind::AgentRun ? 'agent_run' : 'assertion');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
