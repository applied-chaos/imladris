<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\EntityKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The `kind` and `q` filters of the Entity list. */
final class EntityListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['kind' => ['sometimes', Rule::enum(EntityKind::class)], 'q' => ['sometimes', 'string', 'max:100']];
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
