<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ObservationListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['evidence' => ['sometimes', 'string'], 'entity' => ['sometimes', 'string'], 'class_uid' => ['sometimes', 'integer', 'min:0']];
    }

    /** The Evidence Item reference to filter by, if one was given. */
    public function evidence(): ?string
    {
        return $this->filled('evidence') ? $this->string('evidence')->toString() : null;
    }

    /** The Entity reference to filter by, if one was given. */
    public function entity(): ?string
    {
        return $this->filled('entity') ? $this->string('entity')->toString() : null;
    }

    public function classUid(): ?int
    {
        return $this->filled('class_uid') ? $this->integer('class_uid') : null;
    }
}
