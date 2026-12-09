<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\InvestigationStatus;
use Illuminate\Validation\Rule;

/** A new Revision of an Investigation: the whole new content, the Revision it was based on, and why. */
final class ReviseInvestigationRequest extends InvestigationContentRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'status' => ['required', Rule::enum(InvestigationStatus::class)], 'based_on' => ['required', 'uuid']];
    }

    protected function reasonRules(): array
    {
        return ['required', 'string', 'max:1000'];
    }

    protected function status(): InvestigationStatus
    {
        return InvestigationStatus::from($this->string('status')->toString());
    }

    public function basedOn(): string
    {
        return $this->string('based_on')->toString();
    }
}
