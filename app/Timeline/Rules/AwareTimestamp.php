<?php

declare(strict_types=1);

namespace App\Timeline\Rules;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/** An ISO 8601 timestamp that says which timezone it is in: a time without one is a guess. */
final class AwareTimestamp implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i', $value) === 1) {
            try {
                CarbonImmutable::parse($value);

                return;
            } catch (Throwable) {
            }
        }
        $fail('The :attribute must be an ISO 8601 timestamp with a timezone, such as 2026-11-28T02:25:48Z.');
    }

    public static function read(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }
}
