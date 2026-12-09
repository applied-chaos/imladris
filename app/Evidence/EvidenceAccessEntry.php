<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One read of Restricted bytes: who, which Item, the range asked for and the range served. Insert-only.
 *
 * @property string $id
 * @property string $evidence_item_id
 * @property string $principal_id
 * @property string $requested
 * @property string $served
 * @property int $bytes_served
 * @property CarbonImmutable $occurred_at
 */
final class EvidenceAccessEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'evidence_access_log';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::created(static fn (self $entry) => AuditTrail::append(AuditEntity::EvidenceAccessLog, $entry->id, AuditAction::Created, $entry->principal_id, null, $entry->getAttributes()));
    }

    protected function casts(): array
    {
        return ['bytes_served' => 'integer', 'occurred_at' => 'immutable_datetime'];
    }
}
