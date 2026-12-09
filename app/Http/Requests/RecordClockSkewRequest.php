<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class RecordClockSkewRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', 'max:100'],
            'offset_seconds' => ['required', 'integer', 'not_in:0', 'between:-2147483648,2147483647'],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after:valid_from'],
            'rationale' => ['required', 'string', 'max:2000'],
        ];
    }

    public function rationale(): string
    {
        return trim($this->string('rationale')->toString());
    }

    public function from(): CarbonImmutable
    {
        return new CarbonImmutable($this->string('valid_from')->toString());
    }

    public function until(): CarbonImmutable
    {
        return new CarbonImmutable($this->string('valid_until')->toString());
    }
}
