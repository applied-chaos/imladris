<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Immutable once registered (ADR 0002); the database refuses changes to anything but a pending upload.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $title
 * @property EvidenceType $type
 * @property string $description
 * @property string|null $filename
 * @property string $sha256
 * @property int $size_bytes
 * @property EvidenceStatus $status
 * @property string $storage_key
 * @property string|null $multipart_upload_id
 * @property string $source_system
 * @property string $collection_method
 * @property string|null $custody_note
 * @property CarbonImmutable $collected_at
 * @property string $collected_by
 * @property string|null $supersedes_id
 * @property string|null $redacted_from_id
 * @property-read Principal $collector
 * @property-read Collection<int, Evidence> $supersededBy
 */
final class Evidence extends Record
{
    protected $table = 'evidence';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'type' => EvidenceType::class,
            'status' => EvidenceStatus::class,
            'size_bytes' => 'integer',
            'collected_at' => 'immutable_datetime',
        ];
    }

    /**
     * What citations may point at.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCitable(Builder $query): void
    {
        $query->where('status', EvidenceStatus::Registered);
    }

    /** @return BelongsTo<Principal, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'collected_by');
    }

    /** @return BelongsTo<self, $this> */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** @return HasMany<self, $this> */
    public function supersededBy(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_id');
    }

    /** @return BelongsTo<self, $this> */
    public function redactedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'redacted_from_id');
    }

    /** @return HasMany<self, $this> */
    public function redactedCopies(): HasMany
    {
        return $this->hasMany(self::class, 'redacted_from_id');
    }

    /** @return HasMany<CustodyEntry, $this> */
    public function custody(): HasMany
    {
        return $this->hasMany(CustodyEntry::class)->orderBy('id');
    }
}
