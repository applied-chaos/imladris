<?php

declare(strict_types=1);

namespace App\Timeline\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The zone an Event's original timestamp was written in: UTC, an offset such as +02:00, or an IANA name. */
final class SourceZone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ($value === 'UTC' || preg_match('/^[+-]\d{2}:\d{2}$/', $value) === 1 || in_array($value, timezone_identifiers_list(), true))) {
            return;
        }
        $fail('The :attribute must be UTC, an offset such as +02:00, or an IANA zone.');
    }
}
