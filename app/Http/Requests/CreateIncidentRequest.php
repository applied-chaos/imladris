<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateIncidentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function title(): string
    {
        return trim($this->string('title')->toString());
    }

    public function summary(): ?string
    {
        $summary = $this->input('summary');

        return is_string($summary) && trim($summary) !== '' ? trim($summary) : null;
    }
}
