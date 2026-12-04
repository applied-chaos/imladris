<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use Illuminate\Foundation\Http\FormRequest;

final class CiteRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return NewCitation::rules();
    }

    public function citation(): NewCitation
    {
        return NewCitation::fromInput($this->validated());
    }
}
