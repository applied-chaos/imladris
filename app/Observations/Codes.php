<?php

declare(strict_types=1);

namespace App\Observations;

use App\Incidents\Incident;
use Illuminate\Support\Facades\DB;

/** Gap-free per-Incident record codes (HO-001, RL-001). Call inside a transaction: the Incident row lock serialises allocation and a rollback frees the number. */
final class Codes
{
    public static function next(Incident $incident, string $prefix, string $table): string
    {
        Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
        $last = DB::table($table)->where('incident_id', $incident->id)->where('code', 'like', "{$prefix}-%")
            ->selectRaw('coalesce(max(substr(code, ?)::int), 0) as n', [strlen($prefix) + 2])->value('n');

        return sprintf('%s-%03d', $prefix, (is_numeric($last) ? (int) $last : 0) + 1);
    }
}
