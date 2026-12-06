<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class BulkCategoryRequest extends BulkSelectionRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'type' => ['nullable', 'string', Rule::in(['events', 'observations'])], 'category' => ['present', 'nullable', 'string', 'max:50']];
    }

    /** Null clears. */
    public function category(): ?string
    {
        $name = $this->input('category');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
