<?php

declare(strict_types=1);

namespace App\Filters;

/**
 * The `field:value` grammar, pure text to structure. Tokens split on whitespace; `"a phrase"` and bare words are free text;
 * `field:value` is a term, `-field:value` negates it, values may be quoted, and an unquoted value may lead with
 * `>=`, `<=`, `>`, `<` or hold `a..b`. Which fields exist and what their values mean is the registry's business.
 */
final class FilterParser
{
    private const string TOKEN = '/(?<neg>-)?(?:(?<field>[A-Za-z][A-Za-z0-9_]*):)?(?<val>"(?:[^"\\\\]|\\\\.)*"|\S+)/';

    /** @throws FilterException */
    public static function parse(string $input): ParsedFilter
    {
        preg_match_all(self::TOKEN, $input, $matches, PREG_SET_ORDER);
        $text = [];
        $terms = [];
        foreach ($matches as $m) {
            $field = $m['field'] !== '' ? strtolower($m['field']) : null;
            $raw = $m['val'];
            $quoted = str_starts_with($raw, '"');
            if ($quoted && (strlen($raw) < 2 || ! str_ends_with($raw, '"') || str_ends_with($raw, '\\"') && ! str_ends_with($raw, '\\\\"'))) {
                throw new FilterException('Unbalanced quote in filter');
            }
            $value = $quoted ? self::unquote($raw) : $raw;

            if ($field === null) {
                if ($m['neg'] !== '') {
                    $value = '-'.$value;
                }
                if (! $quoted && preg_match('/^[A-Za-z][A-Za-z0-9_]*:$/', $value) === 1) {
                    throw FilterException::badValue(rtrim($value, ':'), '');
                }
                $text[] = $value;

                continue;
            }
            $terms[] = self::term($field, $value, $quoted, $m['neg'] !== '');
        }

        return new ParsedFilter($text, $terms);
    }

    private static function unquote(string $raw): string
    {
        return (string) preg_replace('/\\\\(["\\\\])/', '$1', substr($raw, 1, -1));
    }

    private static function term(string $field, string $value, bool $quoted, bool $negated): Term
    {
        if ($value === '') {
            throw FilterException::badValue($field, '');
        }
        if ($quoted) {
            return new Term($field, Comparator::Eq, $value, $negated);
        }
        foreach (['>=' => Comparator::Gte, '<=' => Comparator::Lte, '>' => Comparator::Gt, '<' => Comparator::Lt] as $prefix => $comparator) {
            if (str_starts_with($value, $prefix)) {
                $rest = substr($value, strlen($prefix));
                if ($rest === '') {
                    throw FilterException::badValue($field, $value);
                }

                return new Term($field, $comparator, $rest, $negated);
            }
        }
        if (str_contains($value, '..')) {
            [$low, $high] = explode('..', $value, 2);
            if ($low === '' || $high === '' || str_contains($high, '..')) {
                throw FilterException::badValue($field, $value);
            }

            return new Term($field, Comparator::Range, $low, $negated, $high);
        }

        return new Term($field, Comparator::Eq, $value, $negated);
    }
}
