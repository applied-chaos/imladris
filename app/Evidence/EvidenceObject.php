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
 * Verified bytes at `originals/sha256/<digest>`, shared by every Evidence Item with that digest. Insert-only.
 *
 * @property string $id
 * @property string $sha256
 * @property int $size
 * @property string $key
 * @property CarbonImmutable $created_at
 */
final class EvidenceObject extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'evidence_objects';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::created(static fn (self $object) => AuditTrail::append(AuditEntity::EvidenceObjects, $object->id, AuditAction::Created, null, null, $object->getAttributes()));
    }

    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
