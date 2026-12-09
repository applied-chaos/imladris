<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\InvestigationStatus;

/** Opening an Investigation: always open, so no status is accepted. */
final class OpenInvestigationRequest extends InvestigationContentRequest
{
    protected function reasonRules(): array
    {
        return ['nullable', 'string', 'max:1000'];
    }

    protected function status(): InvestigationStatus
    {
        return InvestigationStatus::Open;
    }
}
