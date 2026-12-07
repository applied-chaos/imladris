<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\TagData;
use App\Data\TimelineColumnData;

final class JsonRenderer implements Renderer
{
    public function render(ExportContext $ctx): string
    {
        return json_encode([
            'incident' => ['code' => $ctx->incidentCode, 'title' => $ctx->incidentTitle],
            'generated_at' => $ctx->generatedAt->toIso8601ZuluString(),
            'generated_by' => $ctx->generatedBy,
            'ceiling' => $ctx->ceiling?->value,
            'omitted' => $ctx->omitted,
            'filter' => $ctx->filter,
            'columns' => array_map(static fn (TimelineColumnData $c): string => $c->key, $ctx->columns),
            'matched' => count($ctx->events),
            'total' => $ctx->total,
            'events' => array_map(fn (EventData $e): array => $this->record($ctx, $e), $ctx->events),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function record(ExportContext $ctx, EventData $e): array
    {
        return [
            'code' => $e->code,
            'kind' => $e->kind->value,
            'actor_side' => $e->actor_side?->value,
            'basis' => $e->basis?->value,
            'confidence' => $e->confidence,
            'title' => $e->title,
            'description' => $e->description,
            'time' => $e->time,
            'end_time' => $e->end_time,
            'recorded_time' => $e->recorded_time,
            'precision' => $e->precision->value,
            'original_timestamp' => $e->original_timestamp,
            'source_zone' => $e->source_zone,
            'clock_skew' => $e->skew === null ? null : ['host' => $e->skew->host->code, 'offset_seconds' => $e->skew->offset_seconds, 'evidence' => $e->skew->evidence],
            'observations' => array_map(static fn (ObservationRefData $r): array => ['code' => $r->code, 'kind' => $r->kind->value, 'name' => $r->name], $e->observations),
            'sources' => array_map(static fn (ObservationRefData $r): string => $r->code, $e->sources),
            'targets' => array_map(static fn (ObservationRefData $r): string => $r->code, $e->targets),
            'threat_actors' => $e->threat_actors,
            'attack_patterns' => $e->attack_patterns,
            'software' => $e->software,
            'category' => $e->category,
            'tags' => array_map(static fn (TagData $t): string => $t->name, $e->tags),
            'author' => $e->author,
            'recorded_at' => $e->recorded_at,
            'review_state' => $e->review_state->value,
            'citations' => $ctx->options->includeCitations ? array_map(static fn (CitedEvidence $c): array => $c->toArray(), $ctx->citations[$e->code] ?? []) : [],
            'citation_count' => $e->citation_count,
        ];
    }
}
