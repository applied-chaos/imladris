<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Only the envelope is validated here: each item is checked on its own so one bad item does not fail the batch (ADR 0044). */
final class BulkEntitiesRequest extends FormRequest
{
    public const int MAX_ITEMS = 200;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['array'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        $items = $this->input('items');
        assert(is_array($items));

        /** @var list<array<string, mixed>> $list */
        $list = array_values($items);

        return $list;
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }
}
