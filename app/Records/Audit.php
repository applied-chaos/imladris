<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** The only writer of `audit_log` rows: `Record` and `Revisions` call it, nothing else does. */
final class Audit
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function append(string $authorId, string $entityType, string $entityId, string $action, ?array $before, ?array $after): void
    {
        DB::table('audit_log')->insert([
            'occurred_at' => Date::now(),
            'author_id' => $authorId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
        ]);
    }
}
