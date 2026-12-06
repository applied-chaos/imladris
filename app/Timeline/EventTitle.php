<?php

declare(strict_types=1);

namespace App\Timeline;

/** Derives an Event title from its description when none is given (ADR 0038). */
final class EventTitle
{
    public const int MAX = 200;

    public const string FALLBACK = 'Untitled event';

    public static function resolve(?string $title, string $description): string
    {
        $title = $title === null ? '' : trim($title);

        return $title === '' ? self::derive($description) : $title;
    }

    public static function derive(string $description): string
    {
        foreach (preg_split('/\R/u', $description) ?: [] as $line) {
            $text = self::plain($line);
            if ($text !== '') {
                return self::cut($text);
            }
        }

        return self::FALLBACK;
    }

    private static function plain(string $line): string
    {
        $line = trim($line);
        // Fences and rules carry no text.
        if (preg_match('/^(```|~~~|---+$|\*\*\*+$|___+$)/', $line) === 1) {
            return '';
        }
        $line = preg_replace('/^(?:#{1,6}\s+|>\s*)+/u', '', $line) ?? $line;
        $line = preg_replace('/^(?:[-*+]|\d+[.)])\s+/u', '', $line) ?? $line;
        $line = preg_replace('/^\[[ xX]\]\s+/u', '', $line) ?? $line;
        $line = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $line) ?? $line;
        $line = preg_replace('/(\*\*|__|~~|[*_`])/u', '', $line) ?? $line;
        $line = preg_replace('/^#+$/u', '', $line) ?? $line;

        return trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
    }

    private static function cut(string $text): string
    {
        if (mb_strlen($text) <= self::MAX) {
            return $text;
        }
        $head = mb_substr($text, 0, self::MAX - 1);
        $space = mb_strrpos($head, ' ');
        $head = $space !== false && $space > 0 ? mb_substr($head, 0, $space) : $head;

        return rtrim($head, " \t.,;:-").'…';
    }
}
