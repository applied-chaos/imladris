<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Tags\Taggable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The records a bulk change targets: a list of codes, or a filter (Observations) matching them. */
abstract class BulkSelectionRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $max = self::max();

        return [
            'type' => ['nullable', 'string', Rule::in(array_map(static fn (Taggable $t): string => $t->segment(), Taggable::cases()))],
            'codes' => ['nullable', 'array', "max:{$max}"],
            'codes.*' => ['string', 'max:20'],
            'filter' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['codes.max' => 'Select at most '.self::max().' records at once; narrow the selection.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->has('codes') === $this->has('filter')) {
                $validator->errors()->add('codes', 'Give either codes or a filter.');
            }
            if ($this->has('filter') && ! is_string($this->input('type'))) {
                $validator->errors()->add('type', 'A filter needs the type of record it selects.');
            }
        }];
    }

    /** Null when codes alone say what each record is. */
    public function taggable(): ?Taggable
    {
        $type = $this->input('type');

        return is_string($type) ? Taggable::fromSegment($type) : null;
    }

    /** @return list<string>|null */
    public function codes(): ?array
    {
        $codes = $this->input('codes');

        if (! is_array($codes)) {
            return null;
        }

        return array_values(array_unique(array_filter($codes, is_string(...))));
    }

    public function filter(): ?string
    {
        return $this->has('filter') ? $this->string('filter')->toString() : null;
    }

    public static function max(): int
    {
        $max = config('bulk.max');

        return is_int($max) ? $max : 500;
    }
}
