<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use Illuminate\Foundation\Http\FormRequest;

final class ClockSkewRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'offset_seconds' => ['required', 'integer', 'min:-604800', 'max:604800'],
            'note' => ['nullable', 'string', 'max:1000'],
            'citations' => ['required', 'array', 'min:1', 'max:200'],
            'citations.*' => ['array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function offsetSeconds(): int
    {
        return $this->integer('offset_seconds');
    }

    public function note(): string
    {
        return $this->string('note')->toString();
    }

    /** @return non-empty-list<NewCitation> */
    public function citations(): array
    {
        $given = $this->validated('citations');
        assert(is_array($given) && $given !== []);

        return array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $given));
    }
}
