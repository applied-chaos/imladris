<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member who may see a Restricted item's content (ADR 0009). An item with no live rows is unrestricted.
 *
 * @property string $incident_id
 * @property string $evidence_id
 * @property string $principal_id
 * @property-read Principal $principal
 */
final class NamedMember extends Record
{
    protected $table = 'evidence_named_members';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }
}
