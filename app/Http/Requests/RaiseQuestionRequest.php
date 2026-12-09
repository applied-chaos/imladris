<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RaiseQuestionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['question' => ['required', 'string', 'max:2000', 'regex:/\S/']];
    }

    public function question(): string
    {
        return trim($this->string('question')->toString());
    }
}
