<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Tags\TagColour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateSystemTagRequest extends FormRequest
{
    use NormalisesTagName;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => Version::rule(),
            'name' => ['sometimes', 'string', 'regex:/^[a-z0-9:-]{1,50}$/'],
            'color' => ['sometimes', 'nullable', Rule::enum(TagColour::class)],
            'exportable' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Only the fields the body carries; `color: null` clears it.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = [];
        if ($this->has('name')) {
            $changes['name'] = $this->string('name')->toString();
        }
        if ($this->has('color')) {
            $changes['color'] = $this->enum('color', TagColour::class);
        }
        if ($this->has('exportable')) {
            $changes['exportable'] = $this->boolean('exportable');
        }

        return $changes;
    }
}
