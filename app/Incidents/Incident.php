<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Records\Pap;
use App\Records\Record;
use App\Records\Tlp;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $code
 * @property string $title
 * @property string $summary
 * @property IncidentStatus $status
 * @property Tlp $default_tlp
 * @property Pap $default_pap
 */
final class Incident extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->id;
    }

    protected function auditCode(): string
    {
        return $this->code;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'status' => IncidentStatus::class,
            'default_tlp' => Tlp::class,
            'default_pap' => Pap::class,
        ];
    }

    /** @return HasMany<IncidentMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(IncidentMember::class);
    }
}
