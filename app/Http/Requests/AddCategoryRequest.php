<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Categories\CategorySubject;
use App\Observations\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddCategoryRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'subject' => ['required', Rule::enum(CategorySubject::class)],
            'kind' => [Rule::requiredIf(fn (): bool => $this->input('subject') === CategorySubject::Observation->value), Rule::prohibitedIf(fn (): bool => $this->input('subject') === CategorySubject::Event->value), 'nullable', Rule::enum(Kind::class)],
            'name' => ['required', 'string', 'regex:/^[a-z0-9:-]{1,50}$/'],
        ];
    }

    public function subject(): CategorySubject
    {
        $subject = $this->enum('subject', CategorySubject::class);
        assert($subject instanceof CategorySubject);

        return $subject;
    }

    public function kind(): ?Kind
    {
        return $this->enum('kind', Kind::class);
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }
}
