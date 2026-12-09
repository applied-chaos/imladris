<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assertions\AssertionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The page's one filter: the Assertion `type`. */
final class AssertionTypeRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['type' => ['sometimes', Rule::enum(AssertionType::class)]];
    }

    public function type(): ?AssertionType
    {
        return $this->filled('type') ? AssertionType::from($this->string('type')->toString()) : null;
    }
}
