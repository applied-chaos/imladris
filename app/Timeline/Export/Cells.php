<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\TagData;

/** One Event's value in one column, as text, shared by the CSV and PDF renderers. */
final class Cells
{
    public static function value(ExportContext $ctx, EventData $e, string $column): string
    {
        return match ($column) {
            'time' => $e->end_time === null ? $e->time : "{$e->time}/{$e->end_time}",
            'precision' => $e->precision->value,
            'event' => $e->code,
            'title' => $e->title,
            'description' => $e->description,
            'actor_side' => $e->actor_side->value ?? '',
            'basis' => $e->basis->value ?? '',
            'confidence' => $e->confidence === null ? '' : (string) $e->confidence,
            'source' => self::refs($e->sources),
            'target' => self::refs($e->targets),
            'host' => self::refs($e->hosts),
            'user_account' => self::refs($e->user_accounts),
            'threat_actor' => implode('; ', $e->threat_actors),
            'attack_pattern' => implode('; ', $e->attack_patterns),
            'category' => $e->category ?? '',
            'tags' => implode('; ', array_map(static fn (TagData $t): string => $t->name, $e->tags)),
            'author' => $e->author,
            'recorded_at' => $e->recorded_at,
            'citations' => $ctx->options->includeCitations
                ? implode('; ', array_map(static fn (CitedEvidence $c): string => "{$c->evidence} sha256:{$c->sha256}", $ctx->citations[$e->code] ?? []))
                : (string) $e->citation_count,
            'review_state' => $e->review_state->value,
            'tags' => implode('; ', array_map(static fn (TagData $t): string => $t->name, $e->tags)),
            'category' => $e->category ?? '',
            default => '',
        };
    }

    /** @param list<ObservationRefData> $items */
    private static function refs(array $items): string
    {
        return implode('; ', array_map(static fn (ObservationRefData $r): string => "{$r->code} {$r->name}", $items));
    }

    /** @return list<string> */
    public static function originalHeaders(): array
    {
        return ['Recorded time (UTC, no skew)', 'Skew (seconds)', 'Original timestamp', 'Source zone'];
    }

    /** @return list<string> */
    public static function original(EventData $e): array
    {
        return [$e->recorded_time, (string) ($e->skew->offset_seconds ?? 0), $e->original_timestamp, $e->source_zone];
    }
}
