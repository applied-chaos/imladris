<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\EntityKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The page's filters: unlike the API, an empty `kind` or `q` means "no filter". */
final class EntityRegistryRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['kind' => ['sometimes', 'nullable', Rule::enum(EntityKind::class)], 'q' => ['sometimes', 'nullable', 'string', 'max:100']];
    }

    public function kind(): ?EntityKind
    {
        return $this->filled('kind') ? EntityKind::from($this->string('kind')->toString()) : null;
    }

    public function text(): ?string
    {
        return $this->filled('q') ? $this->string('q')->toString() : null;
    }
}
