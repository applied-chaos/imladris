<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $incident_id
 * @property string $principal_id
 * @property string $added_by
 * @property Role $role
 * @property-read Incident $incident
 * @property-read Principal $principal
 * @property-read Principal $adder
 */
final class IncidentMember extends Record
{
    protected $table = 'incident_members';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'role' => Role::class];
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'added_by');
    }
}
