<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assertions\AssertionType;
use App\Http\RequestInput;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssertionListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::enum(AssertionType::class)],
            'withdrawn' => ['sometimes', 'boolean'],
            'as_of' => ['sometimes', 'date'],
            'disposition' => ['sometimes', Rule::enum(Disposition::class)],
            'review_status' => ['sometimes', Rule::enum(ReviewStatus::class)],
        ];
    }

    public function type(): ?AssertionType
    {
        return $this->filled('type') ? AssertionType::from($this->string('type')->toString()) : null;
    }

    public function withdrawn(): ?bool
    {
        return $this->has('withdrawn') ? $this->boolean('withdrawn') : null;
    }

    public function disposition(): ?Disposition
    {
        return $this->filled('disposition') ? Disposition::from($this->string('disposition')->toString()) : null;
    }

    public function reviewStatus(): ?ReviewStatus
    {
        return $this->filled('review_status') ? ReviewStatus::from($this->string('review_status')->toString()) : null;
    }

    public function asOf(): ?CarbonImmutable
    {
        return RequestInput::asOf($this);
    }
}
