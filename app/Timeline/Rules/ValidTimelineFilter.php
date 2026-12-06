<?php

declare(strict_types=1);

namespace App\Timeline\Rules;

use App\Filters\FilterException;
use App\Timeline\TimelineFilters;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidTimelineFilter implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            TimelineFilters::registry()->check(is_string($value) ? $value : '');
        } catch (FilterException $e) {
            $fail($e->getMessage());
        }
    }
}
