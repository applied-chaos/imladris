<?php

declare(strict_types=1);

namespace App\Timeline;

use Illuminate\Validation\ValidationException;

/** The columns a Timeline view or export can show. Time is always shown and always first. */
final class Columns
{
    public const LABELS = [
        'time' => 'Time',
        'precision' => 'Precision',
        'event' => 'Event',
        'title' => 'Title',
        'description' => 'Description',
        'actor_side' => 'Actor',
        'basis' => 'Basis',
        'confidence' => 'Confidence',
        'source' => 'Source',
        'target' => 'Target',
        'host' => 'Host',
        'user_account' => 'User Account',
        'threat_actor' => 'Threat Actor',
        'attack_pattern' => 'Attack Pattern',
        'category' => 'Category',
        'tags' => 'Tags',
        'author' => 'Author',
        'recorded_at' => 'Recorded at',
        'citations' => 'Citations',
        'review_state' => 'Review State',
    ];

    public const DEFAULT = ['time', 'precision', 'event', 'title', 'host', 'citations', 'review_state'];

    /**
     * @param  list<string>|null  $columns
     * @return list<string> Time first, the rest in the order given
     *
     * @throws ValidationException
     */
    public static function normalise(?array $columns, string $field = 'columns'): array
    {
        $columns ??= self::DEFAULT;
        foreach ($columns as $column) {
            if (! isset(self::LABELS[$column])) {
                throw ValidationException::withMessages([$field => ["Unknown column: {$column}."]]);
            }
        }
        if (count(array_unique($columns)) !== count($columns)) {
            throw ValidationException::withMessages([$field => ['Columns must not repeat.']]);
        }

        return ['time', ...array_values(array_filter($columns, static fn (string $c): bool => $c !== 'time'))];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }
}
