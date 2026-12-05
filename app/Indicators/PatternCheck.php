<?php

declare(strict_types=1);

namespace App\Indicators;

use Illuminate\Validation\ValidationException;

/** Checks a pattern for its type at write time and returns the form that is stored and compared (ADR 0033). */
final class PatternCheck
{
    public const MAX_BYTES = 65536;

    /** @throws ValidationException */
    public static function canonical(PatternType $type, string $pattern): string
    {
        $fail = static fn (string $message): ValidationException => ValidationException::withMessages(['pattern' => [$message]]);
        if (trim($pattern) === '') {
            throw $fail('The pattern is required.');
        }
        if (strlen($pattern) > self::MAX_BYTES) {
            throw $fail('The pattern must be at most '.self::MAX_BYTES.' bytes.');
        }
        if (! mb_check_encoding($pattern, 'UTF-8')) {
            throw $fail('The pattern must be valid UTF-8.');
        }

        return match ($type) {
            PatternType::Stix => self::stix($pattern, $fail),
            PatternType::Pcre => self::pcre($pattern, $fail),
            default => $pattern,
        };
    }

    /** @param callable(string): ValidationException $fail */
    private static function stix(string $pattern, callable $fail): string
    {
        try {
            return StixPattern::canonical($pattern);
        } catch (InvalidStixPattern $e) {
            throw $fail(str_contains($e->getMessage(), 'column') ? $e->getMessage() : "{$e->getMessage()} (column {$e->column})");
        }
    }

    /** @param callable(string): ValidationException $fail */
    private static function pcre(string $pattern, callable $fail): string
    {
        $error = null;
        set_error_handler(static function (int $no, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });
        try {
            $ok = preg_match($pattern, '');
        } finally {
            restore_error_handler();
        }
        if ($ok === false) {
            $reason = is_string($error) ? preg_replace('/^preg_match\(\): /', '', $error) : preg_last_error_msg();

            throw $fail("Not a valid PCRE pattern (delimiters included): {$reason}");
        }

        return $pattern;
    }
}
