<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Tags\TagColour;
use Illuminate\Validation\Rule;

final class BulkTagRequest extends BulkSelectionRequest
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
            ...parent::rules(),
            'action' => ['required', Rule::in(['add', 'remove'])],
            'name' => ['required', 'string', 'regex:/^[a-z0-9:-]{1,50}$/'],
            'color' => ['nullable', Rule::enum(TagColour::class)],
        ];
    }

    public function adding(): bool
    {
        return $this->input('action') === 'add';
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function colour(): ?TagColour
    {
        return $this->enum('color', TagColour::class);
    }
}
