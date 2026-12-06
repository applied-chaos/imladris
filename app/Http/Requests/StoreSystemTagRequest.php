<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Tags\TagColour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreSystemTagRequest extends FormRequest
{
    use NormalisesTagName;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^[a-z0-9:-]{1,50}$/'],
            'color' => ['nullable', Rule::enum(TagColour::class)],
            'exportable' => ['sometimes', 'boolean'],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function colour(): ?TagColour
    {
        return $this->enum('color', TagColour::class);
    }

    public function exportable(): bool
    {
        return $this->boolean('exportable');
    }
}
