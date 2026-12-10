<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class OpenRunRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'incident' => ['nullable', 'string'],
            'model' => ['required', 'string', 'max:200'],
            'tools' => ['sometimes', 'array', 'max:100'],
            'tools.*' => ['required', 'string', 'max:200'],
            'purpose' => ['required', 'string', 'max:2000'],
        ];
    }

    public function incident(): ?string
    {
        $incident = $this->input('incident');

        return is_string($incident) && $incident !== '' ? $incident : null;
    }

    /** @return list<string> */
    public function tools(): array
    {
        return array_values(array_map(strval(...), array_filter((array) $this->input('tools', []), is_string(...))));
    }
}
