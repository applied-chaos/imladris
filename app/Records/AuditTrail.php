<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** The only writer of `audit_log` rows; a null author means the system (a queued job), never an unknown person. */
final class AuditTrail
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function append(AuditEntity $entity, string $entityId, AuditAction $action, ?string $authorId, ?array $before, ?array $after): void
    {
        DB::table('audit_log')->insert([
            'occurred_at' => Date::now(),
            'author_id' => $authorId,
            'entity_type' => $entity->value,
            'entity_id' => $entityId,
            'action' => $action->value,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
        ]);
    }
}
