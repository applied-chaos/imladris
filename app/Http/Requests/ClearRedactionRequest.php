<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ClearRedactionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:2000']];
    }

    public function note(): string
    {
        return trim($this->string('note')->toString());
    }
}
