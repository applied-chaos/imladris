<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use Illuminate\Support\Facades\Date;

final class Custody
{
    /** Appends to the Chain of Custody; `$by` null means the system acted. */
    public static function record(Evidence $evidence, ?Principal $by, CustodyAction $action, string $detail, bool $hashVerified = false): CustodyEntry
    {
        return CustodyEntry::query()->create([
            'evidence_id' => $evidence->id,
            'occurred_at' => Date::now(),
            'by_id' => $by?->id,
            'action' => $action,
            'detail' => $detail,
            'hash_verified' => $hashVerified,
        ]);
    }
}
