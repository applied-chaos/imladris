<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\AuditAction;
use App\Records\AuditContent;
use App\Records\AuditEntity;
use App\Records\AuditEntry;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One audit_log row, with the reference of the Incident it belongs to (null if that cannot be resolved). `author` is null for the system (a queued job); `before` and `after` are the raw columns, null where there was no such state; ids, references and times only when `content_withheld` (AuditContent). */
#[TypeScript]
final class AuditEntryData extends Data
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __construct(
        public int $sequence,
        public ?string $incident_reference,
        public string $occurred_at,
        public ?string $author_id,
        public ?string $author,
        public AuditEntity $entity_type,
        public string $entity_id,
        public AuditAction $action,
        #[LiteralTypeScriptType('Record<string, unknown> | null')]
        public ?array $before,
        #[LiteralTypeScriptType('Record<string, unknown> | null')]
        public ?array $after,
        public bool $content_withheld,
    ) {}

    /** @param string|null $incidentReference the Incident the row belongs to (see AuditEntry::incidentReferences) */
    public static function fromEntry(AuditEntry $entry, ?string $incidentReference, bool $withhold = false): self
    {
        return new self(
            $entry->sequence,
            $incidentReference,
            $entry->occurred_at->toIso8601String(),
            $entry->author_id,
            $entry->author?->username,
            $entry->entity_type,
            $entry->entity_id,
            $entry->action,
            $withhold ? AuditContent::referencesOnly($entry->before) : $entry->before,
            $withhold ? AuditContent::referencesOnly($entry->after) : $entry->after,
            $withhold,
        );
    }
}
