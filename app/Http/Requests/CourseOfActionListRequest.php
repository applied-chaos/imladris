<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\ActionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CourseOfActionListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['status' => ['sometimes', Rule::enum(ActionStatus::class)], 'owner' => ['sometimes', 'string', 'max:200'], 'filter' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }

    public function owner(): ?string
    {
        $owner = $this->query('owner');

        return is_string($owner) && $owner !== '' ? $owner : null;
    }
}
