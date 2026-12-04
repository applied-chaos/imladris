<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ProposalState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProposalListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['state' => ['sometimes', Rule::enum(ProposalState::class)]];
    }
}
