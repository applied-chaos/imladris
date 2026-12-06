<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Tags\TagColour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ApplyTagRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => strtolower(trim($name))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^[a-z0-9:-]{1,50}$/'],
            'color' => ['nullable', Rule::enum(TagColour::class)],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    /** Only used when the Tag does not exist yet. */
    public function colour(): ?TagColour
    {
        return $this->enum('color', TagColour::class);
    }
}
