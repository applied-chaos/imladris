<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Findings\NewFindingCitation;
use Illuminate\Foundation\Http\FormRequest;

final class CiteFindingRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return NewFindingCitation::rules();
    }

    public function citation(): NewFindingCitation
    {
        return NewFindingCitation::fromInput($this->validated());
    }
}
