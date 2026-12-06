<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Categories\CategorySubject;
use App\Observations\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CategoryListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'subject' => ['sometimes', Rule::enum(CategorySubject::class)],
            'kind' => ['sometimes', Rule::enum(Kind::class)],
            'include_retired' => ['sometimes', 'boolean'],
        ];
    }
}
